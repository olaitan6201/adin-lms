<?php

namespace App\Http\Controllers\Security;

use App\Enums\MfaMethod;
use App\Http\Controllers\Controller;
use App\Services\Security\BruteForceGate;
use App\Services\Security\MfaChallengeService;
use App\Services\Security\MfaSessionCompletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ChallengeController extends Controller
{
    public function show(Request $request, MfaChallengeService $mfa): Response
    {
        $challenge = $mfa->challenge($request, $request->user());
        $response = Inertia::render('Security/Challenge', [
            'stage' => $challenge->stage->value,
            'method' => $challenge->method?->value,
            'setup' => $challenge->setup?->toArray(),
            'email' => $challenge->email?->toArray(),
            'notice' => $request->session()->get('status'),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function verify(
        Request $request,
        MfaChallengeService $mfa,
        MfaSessionCompletion $completion,
        BruteForceGate $attempts,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($mfa->matches($request, $user, MfaMethod::Authenticator), 403);
        $doors = BruteForceGate::doors('mfa:'.$user->id, (string) $request->ip());
        $attempts->ensureFree('code', 'verification', ...$doors);

        $code = $request->input('code');
        $verification = $mfa->verify(MfaMethod::Authenticator, $user, is_string($code) ? $code : '');
        if ($verification === null) {
            $attempts->strike(...$doors);

            return to_route('security.challenge')->withErrors(['code' => 'Enter a new six-digit code from your authenticator.']);
        }

        $attempts->clear(...$doors);

        return $completion->finish($request, $user, $verification->newlyEnrolled);
    }

    public function verifyBackupCode(
        Request $request,
        MfaChallengeService $mfa,
        BruteForceGate $attempts,
    ): RedirectResponse {
        $user = $request->user();
        $doors = BruteForceGate::doors('mfa:'.$user->id, (string) $request->ip());
        $attempts->ensureFree('backup-code', 'verification', ...$doors);

        $code = $request->input('backup_code');
        if (! $mfa->recoverWithBackupCode($request, $user, is_string($code) ? $code : '')) {
            $attempts->strike(...$doors);

            return to_route('security.challenge')->withErrors(['backup_code' => 'Enter an unused backup code.']);
        }

        $attempts->clear(...$doors);

        return to_route('security.challenge')->with('status', $mfa->recoveryNotice($user));
    }
}
