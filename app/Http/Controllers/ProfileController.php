<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\ProfileResource;
use App\Models\AuthSession;
use App\Services\Authority\ScopedAuthority;
use App\Services\Security\BackupCodeHandoff;
use App\Services\Security\BackupCodes;
use App\Services\Security\TotpEnrollment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(
        Request $request,
        ScopedAuthority $authority,
        TotpEnrollment $enrollment,
        BackupCodes $backups,
        BackupCodeHandoff $handoff,
    ): Response {
        $user = $request->user();
        $authenticatorActive = $enrollment->isActive($user);
        $mfaActive = $user->mfa_method !== null;

        return Inertia::render('Account/Profile', [
            'profile' => ProfileResource::make($request->user())->resolve($request),
            'sharedProgressUrl' => $authority->institutionAllows($request->user(), PermissionCode::ProgressReadApproved)
                ? route('guardian.index', [], false) : null,
            'guardianPermissionsUrl' => $authority->institutionAllows($request->user(), PermissionCode::GrantsManage)
                ? route('guardian.permissions.index', [], false) : null,
            'activeSessions' => $authority->institutionAllows($request->user(), PermissionCode::OperationsManage)
                ? $this->activeSessionRegister() : null,
            'security' => [
                'authenticatorActive' => $authenticatorActive,
                'mfaMethod' => $user->mfa_method?->value,
                'mfaActive' => $mfaActive,
                'backupCodesRemaining' => $backups->remaining($user),
                'canRegenerate' => $mfaActive && $request->session()->get('security.mfa_user') === $user->id,
                'newBackupCodes' => $handoff->pullRegenerated($request, $user),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function activeSessionRegister(): array
    {
        $rows = AuthSession::join('users', 'users.id', '=', 'auth_sessions.user_id')
            ->whereNull('revoked_at')->where('expires_at', '>', now())->where('users.status', 'active')
            ->orderByDesc('last_seen')->orderBy('auth_sessions.id')
            ->simplePaginate(40, ['auth_sessions.id', 'full_name', 'email', 'last_seen', 'expires_at']);

        return ['sessions' => $rows->items(), 'previous' => $rows->previousPageUrl(), 'next' => $rows->nextPageUrl()];
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $request->user()->update($request->safe()->only('full_name'));

        return to_route('profile.edit');
    }
}
