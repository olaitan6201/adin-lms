<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Requests\LoginRequest;
use App\Services\Identity\AccountLookup;
use App\Services\Identity\WorkspaceLanding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SessionController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('Auth/Login', [
            'passwordReset' => $request->session()->get('password_reset', false),
            'invitationAccepted' => $request->session()->get('invitation_accepted', false),
            'institutionSignIn' => filled(config('integrations.oidc')) && filled(config('integrations.oidc_secret'))
                ? route('integrations.oidc.login', absolute: false)
                : null,
        ]);
    }

    public function store(LoginRequest $request, AccountLookup $lookup, WorkspaceLanding $landing): RedirectResponse
    {
        $id = $lookup->loginId($request->validated('email'));
        if (! Auth::attempt([
            'id' => $id,
            'status' => AccountStatus::Active->value,
            'password' => $request->validated('password'),
        ])) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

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
