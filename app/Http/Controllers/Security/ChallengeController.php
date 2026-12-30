<?php

namespace App\Http\Controllers\Security;

use App\Enums\AuthenticationOutcome;
use App\Enums\MfaMethod;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Security\BackupCodes;
use App\Services\Security\BruteForceGate;
use App\Services\Security\EmailOtpEnrollment;
use App\Services\Security\MfaMethodState;
use App\Services\Security\MfaSessionCompletion;
use App\Services\Security\TotpEnrollment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ChallengeController extends Controller
{
    public function show(
        Request $request,
        TotpEnrollment $enrollment,
        EmailOtpEnrollment $emailCodes,
        BackupCodes $backups,
        MfaMethodState $state,
    ): Response {
        $user = $request->user();
        $props = match ($state->effective($user, $request)) {
            MfaMethod::Authenticator => $this->authenticatorProps($request, $enrollment),
            MfaMethod::Email => $this->emailProps($request, $user, $emailCodes, $backups),
            null => $this->chooseProps($request),
        };
        $response = Inertia::render('Security/Challenge', $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function verify(
        Request $request,
        TotpEnrollment $enrollment,
        MfaMethodState $state,
        MfaSessionCompletion $completion,
        BruteForceGate $attempts,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($state->effective($user, $request) === MfaMethod::Authenticator, 403);
        $doors = BruteForceGate::doors('mfa:'.$user->id, (string) $request->ip());
        $attempts->ensureFree('code', 'verification', ...$doors);

        $code = $request->input('code');
        $outcome = $enrollment->verifyOutcome($user, is_string($code) ? $code : '');
        if ($outcome === null) {
            $attempts->strike(...$doors);

            return to_route('security.challenge')->withErrors(['code' => 'Enter a new six-digit code from your authenticator.']);
        }

        $attempts->clear(...$doors);

        return $completion->finish($request, $user, $outcome === AuthenticationOutcome::AuthenticatorEnrolled);
    }

    public function verifyBackupCode(
        Request $request,
        BackupCodes $backups,
        BruteForceGate $attempts,
        MfaMethodState $state,
        EmailOtpEnrollment $emailCodes,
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
        $emailCodes->clearResendLimits($user);
        $request->session()->regenerate(true);
        $request->session()->forget('security.mfa_user');
        $state->forget($request);

        return to_route('security.challenge')->with('status', $user->mfa_method?->recoveryNotice()
            ?? 'Backup code accepted. Set up your sign-in method and new backup codes to finish signing in.');
    }

    /** @return array<string, mixed> */
    private function chooseProps(Request $request): array
    {
        return [
            'stage' => 'choose',
            'method' => null,
            'setup' => null,
            'email' => null,
            'notice' => $request->session()->get('status'),
        ];
    }

    /** @return array<string, mixed> */
    private function authenticatorProps(Request $request, TotpEnrollment $enrollment): array
    {
        $prepared = $enrollment->prepare($request->user());

        return [
            'stage' => $prepared['stage']->value,
            'method' => MfaMethod::Authenticator->value,
            'setup' => $prepared['setup'],
            'email' => null,
            'notice' => $request->session()->get('status'),
        ];
    }

    /** @return array<string, mixed> */
    private function emailProps(
        Request $request,
        User $user,
        EmailOtpEnrollment $emailCodes,
        BackupCodes $backups,
    ): array {
        $locked = $user->mfa_method === MfaMethod::Email;
        $email = $emailCodes->ensureForDisplay($user);

        return [
            'stage' => $locked && $backups->hasActive($user) ? 'challenge' : 'setup',
            'method' => MfaMethod::Email->value,
            'setup' => null,
            'email' => [
                'address' => $user->email,
                'sent' => $email['sent'],
                'expires_at' => $email['expires_at'] instanceof \DateTimeInterface
                    ? $email['expires_at']->format(\DateTimeInterface::ATOM)
                    : null,
                'resend_available_in' => $email['resend_available_in'],
            ],
            'notice' => $request->session()->get('status'),
        ];
    }
}
