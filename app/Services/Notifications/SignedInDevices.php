<?php

namespace App\Services\Notifications;

use App\Enums\AuthenticationOutcome;
use App\Enums\DeviceSessionState;
use App\Models\AuditLog;
use App\Models\AuthSession;
use App\Models\User;
use App\Services\Security\AuthEvents;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The devices a person is signed in on, read from the auth_sessions surface the
 * security desk already uses. The portal records no browser or network location
 * for a session other than the one serving the current request.
 */
final class SignedInDevices
{
    /**
     * @return list<array{session: AuthSession, state: DeviceSessionState, device: string}>
     */
    public function list(User $user, Request $request): array
    {
        $current = $this->currentId($request, $user);
        $agent = $this->describe($request->userAgent());

        return $this->live($user)->orderByDesc('last_seen')->orderBy('id')->get()->map(
            fn (AuthSession $session): array => [
                'session' => $session,
                'state' => $session->id === $current ? DeviceSessionState::CurrentSession : DeviceSessionState::SignedIn,
                'device' => $session->id === $current ? $agent : 'Not recorded for this session',
            ],
        )->all();
    }

    /**
     * Revokes every live session of the signed-in account except the one serving the
     * request. The actor is the authenticated account the controller was asked for,
     * never an identifier from the payload, so a request can neither name another
     * person's sessions nor attribute the revocation to somebody else.
     */
    public function signOutOthers(User $actor, Request $request): int
    {
        $current = $this->currentId($request, $actor);

        return DB::transaction(function () use ($actor, $current): int {
            $revoked = 0;
            $others = $this->live($actor)->when($current, fn (Builder $query) => $query->where('id', '!=', $current))
                ->lockForUpdate()->get();
            foreach ($others as $session) {
                $session->forceFill(['revoked_at' => now()])->save();
                AuthEvents::record($actor, AuthenticationOutcome::SessionRevoked);
                AuditLog::forceCreate([
                    'actor_id' => $actor->id,
                    'subject_key' => AuditLog::subject($session),
                    'action' => AuthenticationOutcome::SessionRevoked->value,
                    'occurred_at' => now(),
                ]);
                $revoked++;
            }

            return $revoked;
        });
    }

    private function live(User $user): Builder
    {
        return AuthSession::where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now());
    }

    private function currentId(Request $request, User $user): ?string
    {
        return $this->live($user)
            ->where('token_digest', hash('sha256', (string) $request->session()->get('security.token')))
            ->value('id');
    }

    private function describe(?string $agent): string
    {
        if ($agent === null || $agent === '') {
            return 'This device';
        }

        $browser = match (true) {
            (bool) preg_match('/Edg\//', $agent) => 'Edge',
            (bool) preg_match('/OPR\//', $agent) => 'Opera',
            (bool) preg_match('/Firefox\//', $agent) => 'Firefox',
            (bool) preg_match('/Chrome\//', $agent) => 'Chrome',
            (bool) preg_match('/Safari\//', $agent) => 'Safari',
            default => 'Browser',
        };
        $platform = match (true) {
            (bool) preg_match('/iPhone/', $agent) => 'iPhone',
            (bool) preg_match('/Android/', $agent) => 'Android',
            (bool) preg_match('/Windows/', $agent) => 'Windows',
            (bool) preg_match('/Macintosh|Mac OS X/', $agent) => 'macOS',
            (bool) preg_match('/Linux/', $agent) => 'Linux',
            default => 'unlisted system',
        };

        return "$browser on $platform";
    }
}
