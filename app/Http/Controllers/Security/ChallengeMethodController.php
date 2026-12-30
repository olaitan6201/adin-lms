<?php

namespace App\Http\Controllers\Security;

use App\Enums\MfaMethod;
use App\Http\Controllers\Controller;
use App\Services\Security\MfaChallengeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ChallengeMethodController extends Controller
{
    public function __invoke(Request $request, MfaChallengeService $mfa): RedirectResponse
    {
        $validated = $request->validate([
            'method' => ['required', 'string', Rule::in([MfaMethod::Authenticator->value, MfaMethod::Email->value])],
        ]);
        $allowed = $mfa->select(
            $request,
            $request->user(),
            MfaMethod::from($validated['method']),
        );
        abort_unless($allowed, 403);

        return to_route('security.challenge');
    }
}
