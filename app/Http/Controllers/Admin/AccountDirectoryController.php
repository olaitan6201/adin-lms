<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Enums\RoleCode;
use App\Enums\ScopeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AccountSearchRequest;
use App\Http\Requests\Admin\InviteAccountRequest;
use App\Http\Requests\Admin\UpdateAccountRecordRequest;
use App\Http\Requests\Admin\UpdateAccountStatusRequest;
use App\Models\Invitation;
use App\Models\RoleGrant;
use App\Models\User;
use App\Services\Admin\PeopleDeskPage;
use App\Services\Identity\AccountAccess;
use App\Services\Identity\AccountAdministration;
use App\Services\Identity\AccountDirectory;
use App\Services\Identity\AccountDirectoryExport;
use App\Services\Identity\AccountInvitation;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountDirectoryController extends Controller
{
    public function index(AccountSearchRequest $request, PeopleDeskPage $desk): Response
    {
        return Inertia::render('Admin/People/Index', $desk->read($request));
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

    public function resend(Request $request, Invitation $invitation, AccountInvitation $service): RedirectResponse
    {
        try {
            $replacement = $service->reissue($request->user()->id, $invitation);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['invitation' => $error->getMessage()]);
        }

        return to_route('accounts.index', ['q' => $replacement->email])
            ->with('status', "Invitation resent to {$replacement->email}.");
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
