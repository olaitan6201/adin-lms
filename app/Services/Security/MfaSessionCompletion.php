<?php

namespace App\Services\Security;

use App\Models\User;
use App\Services\Identity\WorkspaceLanding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Promotes a verified challenge into a workspace session, issuing a fresh display of backup codes
 * whenever the account has none yet (first enrollment or after a backup-code recovery).
 */
final class MfaSessionCompletion
{
    public function __construct(
        private BackupCodes $backups,
        private BackupCodeHandoff $handoff,
        private WorkspaceLanding $landing,
        private MfaMethodState $state,
    ) {}

    public function finish(Request $request, User $user, bool $newlyEnrolled): RedirectResponse
    {
        $request->session()->regenerate(true);
        $this->state->forget($request);

        if ($newlyEnrolled || ! $this->backups->hasActive($user)) {
            $issued = $this->backups->issuePending($user);
            $request->session()->forget('security.mfa_user');
            $this->handoff->put($request, $user, $issued['codes'], $issued['expires_at']->getTimestamp());

            return to_route('security.backup-codes');
        }

        $request->session()->put('security.mfa_user', $user->id);

        return to_route($this->landing->routeName($user));
    }
}
