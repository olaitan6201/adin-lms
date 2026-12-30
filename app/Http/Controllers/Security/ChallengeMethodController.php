<?php

namespace App\Http\Controllers\Security;

use App\Enums\MfaMethod;
use App\Http\Controllers\Controller;
use App\Models\Credential;
use App\Models\User;
use App\Services\Security\EmailOtpEnrollment;
use App\Services\Security\MfaMethodState;
use App\Services\Security\TotpEnrollment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ChallengeMethodController extends Controller
{
    public function __invoke(
        Request $request,
        MfaMethodState $state,
        TotpEnrollment $totp,
        EmailOtpEnrollment $email,
    ): RedirectResponse {
        $validated = $request->validate([
            'method' => ['required', 'string', Rule::in([MfaMethod::Authenticator->value, MfaMethod::Email->value])],
        ]);
        $method = MfaMethod::from($validated['method']);
        $user = $request->user();
        $allowed = DB::transaction(function () use ($user, $method, $totp): bool {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($locked->mfa_method !== null) {
                return false;
            }
            if ($method === MfaMethod::Email && $totp->isActive($locked)) {
                return false;
            }
            if ($method === MfaMethod::Email) {
                Credential::where('user_id', $user->id)->where('kind', 'totp')->whereNotNull('expires_at')->delete();

                return true;
            }
            Credential::where('user_id', $user->id)->where('kind', 'email_code')->delete();

            return true;
        });
        if (! $allowed) {
            abort(403);
        }
        $state->remember($request, $method);
        if ($method === MfaMethod::Authenticator) {
            $totp->prepare($user);
        } else {
            $email->dispatchCode($user);
        }

        return to_route('security.challenge');
    }
}
