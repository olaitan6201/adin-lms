<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Enums\PermissionCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AccountSearchRequest;
use App\Http\Requests\Admin\StoreAccountRequest;
use App\Http\Requests\Admin\UpdateAccountStatusRequest;
use App\Http\Resources\Admin\AccountSummaryResource;
use App\Models\User;
use App\Services\Authority\RoleMatrix;
use App\Services\Authority\ScopedAuthority;
use App\Services\Identity\AccountAdministration;
use App\Services\Identity\AccountDirectory;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountDirectoryController extends Controller
{
    public function index(AccountSearchRequest $request, AccountDirectory $directory, ScopedAuthority $authority): Response
    {
        $search = $request->validated('q') ?? '';
        $accounts = $directory->search($search);
        $actor = $request->user();
        $inspectRoles = $actor->can('viewAccess', User::class);
        $students = $authority->institutionAllows($actor, PermissionCode::RosterRead);
        $records = array_map(
            fn (User $account): array => (new AccountSummaryResource($account))
                ->withRoles($inspectRoles)
                ->resolve($request),
            $accounts->items(),
        );
        $page = fn (int $number): string => route('accounts.index', array_filter([
            'q' => $search,
            'page' => $number,
        ], static fn (mixed $value): bool => $value !== '' && $value !== null), false);

        return Inertia::render('Admin/People/Index', [
            'accounts' => $records,
            'q' => $search,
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
            ],
            'role_matrix' => RoleMatrix::rows(),
            'permission_codes' => array_map(
                fn (PermissionCode $code): string => $code->value,
                PermissionCode::cases(),
            ),
            'directory_href' => route('accounts.index', absolute: false),
            'provision_href' => route('accounts.store', absolute: false),
            'students_href' => $students ? route('students.index', absolute: false) : null,
            'flash' => $request->session()->get('status'),
            'flash_focus' => $request->session()->get('focus'),
        ]);
    }

    public function store(StoreAccountRequest $request, AccountAdministration $service): RedirectResponse
    {
        $data = $request->validated();
        try {
            $service->provision($request->user()->id, $data['email'], $data['full_name']);
        } catch (DomainException|UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'This account could not be provisioned. Check the email and your permissions.']);
        }

        return to_route('accounts.index', ['q' => $data['email']])
            ->with('status', "Account created for {$data['email']}.");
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
}
