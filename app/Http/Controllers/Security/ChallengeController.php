<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Services\Identity\WorkspaceLanding;
use App\Services\Security\BruteForceGate;
use App\Services\Security\TotpEnrollment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChallengeController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Security/Challenge');
    }

    public function verify(Request $request, TotpEnrollment $enrollment, WorkspaceLanding $landing, BruteForceGate $attempts): RedirectResponse
    {
        $doors = BruteForceGate::doors('mfa:'.$request->user()->id, (string) $request->ip());
        $attempts->ensureFree('code', 'verification', ...$doors);

        $code = $request->input('code');
        if (! $enrollment->verify($request->user(), is_string($code) ? $code : '')) {
            $attempts->strike(...$doors);

            return to_route('security.challenge')->withErrors(['code' => 'Enter a new six-digit code from your authenticator.']);
        }

        // A code that was simply late is not an attacker: the window opens again the moment the owner is through.
        $attempts->clear(...$doors);
        $request->session()->regenerate(true);
        $request->session()->put('security.mfa_user', $request->user()->id);

        return to_route($landing->routeName($request->user()));
    }
}
