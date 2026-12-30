<?php

namespace App\Http\Controllers\Security;

use App\Enums\AuthenticationOutcome;
use App\Enums\MfaMethod;
use App\Http\Controllers\Controller;
use App\Services\Security\BruteForceGate;
use App\Services\Security\EmailOtpEnrollment;
use App\Services\Security\MfaMethodState;
use App\Services\Security\MfaSessionCompletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailChallengeController extends Controller
{
    public function verify(
        Request $request,
        EmailOtpEnrollment $enrollment,
        MfaMethodState $state,
        MfaSessionCompletion $completion,
        BruteForceGate $attempts,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($state->effective($user, $request) === MfaMethod::Email, 403);
        $doors = BruteForceGate::doors('mfa:'.$user->id, (string) $request->ip());
        $attempts->ensureFree('code', 'verification', ...$doors);

        $code = $request->input('code');
        $outcome = $enrollment->verifyOutcome($user, is_string($code) ? $code : '');
        if ($outcome === null) {
            $attempts->strike(...$doors);

            return to_route('security.challenge')->withErrors(['code' => 'Enter the code we emailed to you.']);
        }

        $attempts->clear(...$doors);

        return $completion->finish($request, $user, $outcome === AuthenticationOutcome::EmailCodeEnrolled);
    }

    public function send(Request $request, EmailOtpEnrollment $enrollment, MfaMethodState $state): RedirectResponse
    {
        $user = $request->user();
        abort_unless($state->effective($user, $request) === MfaMethod::Email, 403);
        if (! $enrollment->dispatchCode($user)) {
            $wait = max(1, $enrollment->resendAvailableIn($user));

            return to_route('security.challenge')->withErrors([
                'email_code' => "Please wait {$wait} seconds before requesting another code.",
            ]);
        }

        return to_route('security.challenge')->with('status', 'We sent a new code to your email.');
    }
}
