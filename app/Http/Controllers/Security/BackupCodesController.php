<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Services\Identity\WorkspaceLanding;
use App\Services\Security\BackupCodeHandoff;
use App\Services\Security\BackupCodes;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class BackupCodesController extends Controller
{
    public function show(Request $request, BackupCodeHandoff $handoff, WorkspaceLanding $landing): Response|RedirectResponse
    {
        $user = $request->user();
        $pending = $handoff->pull($request, $user);
        if ($pending === null) {
            return $request->session()->get('security.mfa_user') === $user->id
                ? to_route($landing->routeName($user))
                : to_route('security.challenge');
        }

        $response = Inertia::render('Security/BackupCodes', [
            'codes' => $pending['codes'],
            'expiresAt' => CarbonImmutable::createFromTimestampUTC($pending['expires_at'])->toIso8601String(),
            'account' => $user->email,
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function acknowledge(
        Request $request,
        BackupCodeHandoff $handoff,
        BackupCodes $backups,
        WorkspaceLanding $landing,
    ): RedirectResponse {
        $request->validate(
            ['acknowledged' => ['accepted']],
            ['acknowledged.accepted' => 'Confirm that you have saved your backup codes.'],
        );
        $user = $request->user();
        $pending = $handoff->pull($request, $user);
        $handoff->forget($request);
        if ($pending === null || ! $backups->activatePending($user)) {
            return to_route('security.challenge')->withErrors([
                'code' => 'Your backup code display expired. Verify your authenticator again to get new codes.',
            ]);
        }

        $request->session()->regenerate(true);
        $request->session()->put('security.mfa_user', $user->id);

        return to_route($landing->routeName($user));
    }
}
