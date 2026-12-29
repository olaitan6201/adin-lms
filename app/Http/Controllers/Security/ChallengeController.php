<?php

namespace App\Http\Controllers\Security;

use App\Enums\AuthenticationOutcome;
use App\Http\Controllers\Controller;
use App\Services\Identity\WorkspaceLanding;
use App\Services\Security\BackupCodeHandoff;
use App\Services\Security\BackupCodes;
use App\Services\Security\BruteForceGate;
use App\Services\Security\TotpEnrollment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ChallengeController extends Controller
{
    public function show(Request $request, TotpEnrollment $enrollment): Response
    {
        $prepared = $enrollment->prepare($request->user());
        $response = Inertia::render('Security/Challenge', [
            'stage' => $prepared['stage']->value,
            'setup' => $prepared['setup'],
            'notice' => $request->session()->get('status'),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function verify(
        Request $request,
        TotpEnrollment $enrollment,
        BackupCodes $backups,
        BackupCodeHandoff $handoff,
        WorkspaceLanding $landing,
        BruteForceGate $attempts,
    ): RedirectResponse {
        $user = $request->user();
        $doors = BruteForceGate::doors('mfa:'.$user->id, (string) $request->ip());
        $attempts->ensureFree('code', 'verification', ...$doors);

        $code = $request->input('code');
        $outcome = $enrollment->verifyOutcome($user, is_string($code) ? $code : '');
        if ($outcome === null) {
            $attempts->strike(...$doors);

            return to_route('security.challenge')->withErrors(['code' => 'Enter a new six-digit code from your authenticator.']);
        }

        // A code that was simply late is not an attacker: the window opens again the moment the owner is through.
        $attempts->clear(...$doors);
        $request->session()->regenerate(true);
        if ($outcome === AuthenticationOutcome::AuthenticatorEnrolled || ! $backups->hasActive($user)) {
            $issued = $backups->issuePending($user);
            $request->session()->forget('security.mfa_user');
            $handoff->put($request, $user, $issued['codes'], $issued['expires_at']->getTimestamp());

            return to_route('security.backup-codes');
        }

        $request->session()->put('security.mfa_user', $user->id);

        return to_route($landing->routeName($user));
    }

    public function verifyBackupCode(
        Request $request,
        BackupCodes $backups,
        BruteForceGate $attempts,
    ): RedirectResponse {
        $user = $request->user();
        $doors = BruteForceGate::doors('mfa:'.$user->id, (string) $request->ip());
        $attempts->ensureFree('backup-code', 'verification', ...$doors);

        $code = $request->input('backup_code');
        if (! $backups->recover($user, is_string($code) ? $code : '')) {
            $attempts->strike(...$doors);

            return to_route('security.challenge')->withErrors(['backup_code' => 'Enter an unused backup code.']);
        }

        $attempts->clear(...$doors);
        $request->session()->regenerate(true);
        $request->session()->forget('security.mfa_user');

        return to_route('security.challenge')->with('status', 'Backup code accepted. Set up a new authenticator and new backup codes to finish signing in.');
    }
}
