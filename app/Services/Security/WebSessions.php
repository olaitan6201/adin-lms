<?php

namespace App\Services\Security;

use App\Enums\AuthenticationOutcome;
use App\Models\AuthSession;
use App\Models\User;
use App\Services\Integrations\PortalSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WebSessions
{
    public static function revokeAll(User $user): void
    {
        AuthSession::where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    /** The account's idle timeout falls back to the institution-wide session lifetime. */
    public static function idleMinutes(User $user): int
    {
        return $user->idle_timeout_minutes ?? (int) config('session.lifetime');
    }

    public function start(Request $request, User $user): void
    {
        $token = Str::random(64);
        if ($request->attributes->has(PortalSession::DEADLINE)) {
            $token = 'portal:'.$token;
        }
        AuthSession::forceCreate([
            'user_id' => $user->id, 'token_digest' => hash('sha256', $token),
            'last_seen' => now(), 'expires_at' => $this->expiry($request, $user),
        ]);
        $request->session()->forget('security.mfa_user');
        $request->session()->put('security.token', $token);
    }

    public function current(Request $request, User $user): bool
    {
        return $this->matching($request, $user)->whereNull('revoked_at')->where('expires_at', '>', now())->exists();
    }

    public function touch(Request $request, User $user): bool
    {
        return DB::transaction(function () use ($request, $user): bool {
            $session = $this->matching($request, $user)->lockForUpdate()->first();
            if (! $session || $session->revoked_at !== null) {
                return false;
            }

            if ($session->expires_at->lte(now())) {
                $session->revoked_at = now();
                $session->save();
                AuthEvents::record($user, AuthenticationOutcome::SessionExpired);

                return false;
            }

            $session->last_seen = now();
            $session->expires_at = $this->expiry($request, $user);
            $session->save();

            return true;
        });
    }

    public function end(Request $request, User $user): void
    {
        $this->matching($request, $user)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    private function expiry(Request $request, User $user): Carbon
    {
        $idle = now()->addMinutes(self::idleMinutes($user));
        $deadline = $request->attributes->get(PortalSession::DEADLINE);

        return is_int($deadline) && $deadline < $idle->timestamp ? $idle->setTimestamp($deadline) : $idle;
    }

    private function matching(Request $request, User $user): Builder
    {
        return AuthSession::where('user_id', $user->id)->where('token_digest', hash('sha256', (string) $request->session()->get('security.token')));
    }
}
