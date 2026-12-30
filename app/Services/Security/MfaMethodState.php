<?php

namespace App\Services\Security;

use App\Enums\MfaMethod;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Resolves the factor a challenge belongs to: a locked method on the account always wins, while
 * the session only carries a choice until the first successful proof locks it permanently.
 */
final class MfaMethodState
{
    public const PENDING_KEY = 'security.mfa_pending_method';

    public function effective(User $user, Request $request): ?MfaMethod
    {
        if ($user->mfa_method instanceof MfaMethod) {
            return $user->mfa_method;
        }

        return $this->pending($request);
    }

    public function pending(Request $request): ?MfaMethod
    {
        $value = $request->session()->get(self::PENDING_KEY);

        return is_string($value) ? MfaMethod::tryFrom($value) : null;
    }

    public function remember(Request $request, MfaMethod $method): void
    {
        $request->session()->put(self::PENDING_KEY, $method->value);
    }

    public function forget(Request $request): void
    {
        $request->session()->forget(self::PENDING_KEY);
    }
}
