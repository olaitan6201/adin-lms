<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Enums\PermissionCode;
use App\Enums\ReferenceKind;
use App\Enums\RoleCode;
use App\Enums\ScopeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AccountSearchRequest;
use App\Http\Requests\Admin\InviteAccountRequest;
use App\Http\Requests\Admin\UpdateAccountRecordRequest;
use App\Http\Requests\Admin\UpdateAccountStatusRequest;
use App\Models\RoleGrant;
use App\Models\User;
use App\Services\Admin\AccountDirectoryPayloads;
use App\Services\Admin\PeopleDeskReadModel;
use App\Services\Authority\RoleMatrix;
use App\Services\Authority\ScopedAuthority;
use App\Services\Identity\AccountAccess;
use App\Services\Identity\AccountAdministration;
use App\Services\Identity\AccountDirectory;
use App\Services\Identity\AccountDirectoryExport;
use App\Services\Identity\AccountInvitation;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountDirectoryController extends Controller
{
    public function index(
        AccountSearchRequest $request,
        AccountDirectory $directory,
        ScopedAuthority $authority,
        PeopleDeskReadModel $reads,
        AccountDirectoryPayloads $payloads,
    ): Response {
        $search = $request->validated('q') ?? '';
        $facets = $request->facets();
        $accounts = $directory->search($search, $facets['status'], $facets['role'], $request->user());
        $actor = $request->user();
        $inspectRoles = $actor->can('viewAccess', User::class);
        $students = $authority->institutionAllows($actor, PermissionCode::RosterRead);
        $monitor = $authority->institutionAllows($actor, PermissionCode::OperationsManage);
        $trail = array_filter([
            'q' => $search,
            'status' => $facets['status']?->value,
            'role' => $facets['role']?->value,
        ], static fn (mixed $value): bool => $value !== '' && $value !== null);
        $page = fn (int $number): string => route('accounts.index', $trail + ['page' => $number], false);
        $studentPage = fn (int $number): string => route('accounts.index', $trail + ['student_page' => $number], false);
        $studentRecords = $students ? $reads->studentRecords() : ['rows' => [], 'previous' => null, 'next' => null];

        return Inertia::render('Admin/People/Index', [
            'accounts' => $payloads->accounts($accounts, $request, $inspectRoles),
            'q' => $search,
            'filters' => ['status' => $facets['status']?->value, 'role' => $facets['role']?->value],
            'pagination' => [
                'previous' => $accounts->onFirstPage() ? null : $page($accounts->currentPage() - 1),
                'next' => $accounts->hasMorePages() ? $page($accounts->currentPage() + 1) : null,
            ],
            'self' => $actor->id,
            'permissions' => [
                'provision' => $actor->can('create', User::class),
                'inspect_roles' => $inspectRoles,
                'change_status' => $actor->can('updateStatus', User::class),
                'students' => $students,
                'revoke_sessions' => $monitor,
            ],
            'counts' => $reads->tabCounts($students),
            'student_records' => $studentRecords['rows'],
            'student_pagination' => [
                'previous' => $studentRecords['previous'] === null ? null : $studentPage($studentRecords['previous']),
                'next' => $studentRecords['next'] === null ? null : $studentPage($studentRecords['next']),
            ],
            'student_stats' => $students ? $reads->studentStats()->summary() : null,
            'role_matrix' => RoleMatrix::rows(),
            'role_register' => $reads->roleRegister(),
            'permission_codes' => array_map(
                fn (PermissionCode $code): string => $code->value,
                PermissionCode::cases(),
            ),
            'directory_href' => route('accounts.index', absolute: false),
            'export_href' => route('accounts.export', $trail, false),
            'invite_href' => route('accounts.invite', absolute: false),
            'reference_hrefs' => [
                'faculty' => route('accounts.references', ['kind' => ReferenceKind::Faculty->value], false),
                'department' => route('accounts.references', ['kind' => ReferenceKind::Department->value], false),
                'offering' => route('accounts.references', ['kind' => ReferenceKind::Offering->value], false),
            ],
            'students_href' => $students ? route('students.index', absolute: false) : null,
            'idle_minutes' => (int) config('session.lifetime'),
            'access' => $payloads->person($request, $request->validated('account'), $inspectRoles),
            'student_record' => $payloads->learner($request, $request->validated('student'), $students),
            'flash' => $request->session()->get('status'),
            'flash_focus' => $request->session()->get('focus'),
        ]);
    }

    public function export(
        AccountSearchRequest $request,
        AccountDirectory $directory,
        AccountDirectoryExport $export,
    ): StreamedResponse {
        $search = $request->validated('q') ?? '';
        $facets = $request->facets();

        return $export->stream(
            $request->user(),
            $directory->query($search, $facets['status'], $facets['role'], $request->user()),
            $search,
            $facets['status'],
            $facets['role'],
        );
    }

    public function invite(InviteAccountRequest $request, AccountInvitation $service): RedirectResponse
    {
        $data = $request->validated();
        try {
            $service->invite(
                $request->user()->id,
                $data['email'],
                $data['full_name'],
                RoleCode::from($data['role']),
                $data['reference'] ?? '',
            );
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['email' => $error->getMessage()]);
        }

        return to_route('accounts.index', ['q' => $data['email']])
            ->with('status', "Invitation sent to {$data['email']}.");
    }

    public function update(UpdateAccountStatusRequest $request, User $account, AccountAdministration $service): RedirectResponse
    {
        $status = AccountStatus::from($request->validated('status'));
        $previous = $account->status;
        try {
            $service->changeStatus($request->user()->id, $account->id, $status === AccountStatus::Suspended);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['status' => $error->getMessage()]);
        }

        if ($previous === $status) {
            return back();
        }

        $message = $status === AccountStatus::Suspended
            ? "Suspended {$account->full_name}. Their active sessions were signed out."
            : "Reactivated {$account->full_name}.";

        return back()
            ->with('status', $message)
            ->with('focus', $account->id);
    }

    /**
     * The person drawer's Save changes: the identity card fields the prototype makes
     * editable. Staff ID and email are immutable; the role assignment replaces the
     * account's first grant, and re-saving a scoped role with a reference re-records
     * its scope. One transaction, so a failure in one field leaves the others
     * untouched.
     */
    public function save(
        UpdateAccountRecordRequest $request,
        User $account,
        AccountAccess $access,
        AccountAdministration $administration,
    ): RedirectResponse {
        $data = $request->validated();
        $role = filled($data['role'] ?? null) ? RoleCode::from($data['role']) : null;
        $reference = $data['reference'] ?? '';
        $current = RoleGrant::query()->where('user_id', $account->id)->first();

        try {
            DB::transaction(function () use ($request, $account, $access, $administration, $role, $reference, $current, $data): void {
                $administration->updateRecord(
                    $request->user()->id,
                    $account,
                    $data['idle_minutes'] ?? null,
                );

                if ($role === null) {
                    return;
                }

                $roleUnchanged = $current?->role->code === $role;
                if ($roleUnchanged && (! filled($reference) || $role->scope() === ScopeType::Institution)) {
                    return;
                }

                if (! $request->user()->can('manageGrants', $account)) {
                    throw ValidationException::withMessages([
                        'role' => 'Assigning a role requires grant authority for this account.',
                    ]);
                }

                if ($current !== null) {
                    $access->revoke($request->user(), $account, $current->id);
                }
                $access->grant($request->user(), $account, $role, $reference);
            });
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['record' => $error->getMessage()]);
        }

        return back()->with('status', "Saved changes for {$account->full_name}.");
    }
}
