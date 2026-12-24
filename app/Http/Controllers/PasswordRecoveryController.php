<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResetLinkRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Jobs\SendAccountResetLink;
use App\Models\User;
use App\Services\Identity\PasswordRecovery;
use App\Services\Security\BruteForceGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordRecoveryController extends Controller
{
    public function send(ResetLinkRequest $request, BruteForceGate $attempts): RedirectResponse
    {
        // A link is a mail send and a claim about an account, so it is metered by the mailbox asked for and by the
        // one asking. Neither allowance is forgiven when the door accepts: it accepts whoever the sender was.
        $doors = $this->doors($request);
        $attempts->ensureFree('email', 'recovery', ...$doors);
        $attempts->strike(...$doors);

        SendAccountResetLink::dispatch(User::canonicalEmail($request->validated('email')));

        return to_route('password.request')->with('link_requested', true);
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private function doors(Request $request): array
    {
        return BruteForceGate::doors((string) $request->input('email'), (string) $request->ip());
    }

    public function requestLink(Request $request): Response
    {
        return Inertia::render('Auth/ForgotPassword', ['requested' => $request->session()->get('link_requested', false)]);
    }

    public function edit(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', ['email' => $request->string('email', '', true)->toString(), 'token' => $token]);
    }

    public function update(ResetPasswordRequest $request, PasswordRecovery $recovery, BruteForceGate $attempts): RedirectResponse
    {
        $doors = $this->doors($request);
        $attempts->ensureFree('token', 'reset', ...$doors);

        if (! $recovery->reset($request->validated('email'), $request->validated('token'), $request->validated('password'))) {
            $attempts->strike(...$doors);

            throw ValidationException::withMessages(['token' => 'This reset link is invalid or has expired. Request a new link.']);
        }

        $attempts->clear(...$doors);

        return to_route('login')->with('password_reset', true);
    }
}
