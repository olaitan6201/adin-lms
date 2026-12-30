<?php

namespace App\Services\Security;

use App\Enums\AuthenticationOutcome;
use App\Enums\MfaMethod;
use App\Jobs\SendMfaCode;
use App\Models\Credential;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Issues and consumes emailed six-digit sign-in codes. Only a keyed HMAC over the account id,
 * credential id (per-challenge nonce) and code is stored, never the plaintext code.
 */
final class EmailOtpEnrollment
{
    public const TTL_MINUTES = 10;

    public function __construct(private EmailOtpThrottle $throttle) {}

    public static function ttlMinutes(): int
    {
        $configured = (int) config('integrations.mfa.drivers.email.code_ttl_minutes', self::TTL_MINUTES);

        return $configured > 0 ? $configured : self::TTL_MINUTES;
    }

    /**
     * @return array{code: string, expires_at: Carbon}
     */
    public function issue(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            Credential::where('user_id', $user->id)->where('kind', 'email_code')->lockForUpdate()->delete();

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $id = (string) Str::uuid7();
            $expires = now()->addMinutes(self::ttlMinutes());
            Credential::forceCreate([
                'id' => $id,
                'user_id' => $user->id,
                'kind' => 'email_code',
                'protected_value' => $this->mac($user->id, $id, $code),
                'expires_at' => $expires,
            ]);

            return ['code' => $code, 'expires_at' => $expires];
        });
    }

    public function verifyOutcome(User $user, #[\SensitiveParameter] string $code): ?AuthenticationOutcome
    {
        return DB::transaction(function () use ($user, $code): ?AuthenticationOutcome {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($locked->mfa_method === MfaMethod::Authenticator) {
                return null;
            }

            $credential = Credential::where('user_id', $user->id)
                ->where('kind', 'email_code')
                ->whereNotNull('expires_at')
                ->lockForUpdate()
                ->first();
            $valid = $credential !== null
                && $credential->expires_at->isFuture()
                && preg_match('/\A[0-9]{6}\z/', $code) === 1
                && hash_equals($credential->protected_value, $this->mac($user->id, $credential->id, $code));
            if (! $valid) {
                AuthEvents::record($user, AuthenticationOutcome::EmailCodeFailed);

                return null;
            }

            $enrolled = $locked->mfa_method === null;
            if ($enrolled) {
                User::whereKey($user->id)->whereNull('mfa_method')->update(['mfa_method' => MfaMethod::Email->value]);
                $user->forceFill(['mfa_method' => MfaMethod::Email])->syncOriginalAttribute('mfa_method');
            }
            Credential::where('user_id', $user->id)->where('kind', 'email_code')->delete();
            $outcome = $enrolled ? AuthenticationOutcome::EmailCodeEnrolled : AuthenticationOutcome::EmailCodeAccepted;
            AuthEvents::record($user, $outcome);
            $this->clearResendLimits($user);

            return $outcome;
        });
    }

    public function resendAvailableIn(User $user): int
    {
        $wait = $this->throttle->availableIn($user);
        $active = $this->active($user);
        if ($active?->created_at !== null) {
            $elapsed = now()->getTimestamp() - $active->created_at->getTimestamp();
            $wait = max($wait, max(0, EmailOtpThrottle::RESEND_SECONDS - $elapsed));
        }

        return max(0, $wait);
    }

    /**
     * @return array{address: string, sent: bool, expires_at: ?\DateTimeInterface, resend_available_in: int}
     */
    public function ensureForDisplay(User $user): array
    {
        $active = $this->active($user);
        $requested = false;
        if ($active === null && $this->resendAvailableIn($user) === 0) {
            $requested = $this->dispatchCode($user);
            $active = $requested ? $this->active($user) : null;
        }

        return [
            'address' => $user->email,
            'sent' => $active !== null || $requested || $this->throttle->cooldownAvailableIn($user) > 0,
            'expires_at' => $active?->expires_at?->toImmutable(),
            'resend_available_in' => $this->resendAvailableIn($user),
        ];
    }

    public function dispatchCode(User $user): bool
    {
        if ($this->resendAvailableIn($user) > 0 || ! $this->throttle->claim($user)) {
            return false;
        }
        DB::transaction(function () use ($user): void {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            Credential::where('user_id', $user->id)->where('kind', 'email_code')->delete();
        });
        SendMfaCode::dispatch($user->id);

        return true;
    }

    public function clearResendLimits(User $user): void
    {
        $this->throttle->clear($user);
    }

    public function active(User $user): ?Credential
    {
        return Credential::where('user_id', $user->id)
            ->where('kind', 'email_code')
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now())
            ->orderByDesc('created_at')
            ->first();
    }

    private function mac(string $userId, string $credentialId, #[\SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', $userId.':'.$credentialId.':'.$code, (string) config('app.key'));
    }
}
