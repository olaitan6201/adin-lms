<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Services\Identity\AccountLookup;
use App\Services\Identity\StudentCutover;
use App\Services\Identity\WorkspaceLanding;
use App\Services\Integrations\PortalRegistration;
use App\Services\Security\BruteForceGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SessionController extends Controller
{
    public function create(Request $request, PortalRegistration $portal): Response
    {
        $configured = config('student-sso.enabled') === true
            ? $portal->configured()
            : filled(config('integrations.oidc')) && filled(config('integrations.oidc_secret'));

        return Inertia::render('Auth/Login', [
            'passwordReset' => $request->session()->get('password_reset', false),
            'institutionSignIn' => $configured
                ? route('integrations.oidc.login', absolute: false)
                : null,
        ]);
    }

    public function store(
        LoginRequest $request,
        AccountLookup $lookup,
        WorkspaceLanding $landing,
        BruteForceGate $attempts,
        StudentCutover $cutover,
    ): RedirectResponse {
        $email = (string) $request->validated('email');
        $doors = BruteForceGate::doors($email, (string) $request->ip());
        $attempts->ensureFree('email', 'sign-in', ...$doors);

        $cutover->ensureConfigured();
        $id = $lookup->loginId($email);
        if (! Auth::attemptWhen([
            'id' => $id,
            'status' => AccountStatus::Active->value,
            'password' => $request->validated('password'),
        ], fn (User $user): bool => ! $cutover->requiresPortal($user))) {
            $attempts->strike(...$doors);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $attempts->clear(...$doors);
        $request->session()->regenerate();
        $request->session()->put(EnsureActiveAccount::VERSION, Auth::user()->auth_version);

        return $landing->afterPassword($request);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('home');
    }
}
