<?php

namespace App\Http\Controllers\Security;

use App\Enums\MfaMethod;
use App\Http\Controllers\Controller;
use App\Services\Security\BruteForceGate;
use App\Services\Security\MfaChallengeService;
use App\Services\Security\MfaSessionCompletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailChallengeController extends Controller
{
    public function verify(
        Request $request,
        MfaChallengeService $mfa,
        MfaSessionCompletion $completion,
        BruteForceGate $attempts,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($mfa->matches($request, $user, MfaMethod::Email), 403);
        $doors = BruteForceGate::doors('mfa:'.$user->id, (string) $request->ip());
        $attempts->ensureFree('code', 'verification', ...$doors);

        $code = $request->input('code');
        $verification = $mfa->verify(MfaMethod::Email, $user, is_string($code) ? $code : '');
        if ($verification === null) {
            $attempts->strike(...$doors);

            return to_route('security.challenge')->withErrors(['code' => 'Enter the code we emailed to you.']);
        }

        $attempts->clear(...$doors);

        return $completion->finish($request, $user, $verification->newlyEnrolled);
    }

    public function send(Request $request, MfaChallengeService $mfa): RedirectResponse
    {
        $user = $request->user();
        abort_unless($mfa->matches($request, $user, MfaMethod::Email), 403);
        if (! $mfa->send(MfaMethod::Email, $user)) {
            $wait = max(1, $mfa->resendAvailableIn(MfaMethod::Email, $user));

            return to_route('security.challenge')->withErrors([
                'email_code' => "Please wait {$wait} seconds before requesting another code.",
            ]);
        }

        return to_route('security.challenge')->with('status', 'We sent a new code to your email.');
    }
}
