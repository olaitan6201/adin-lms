<?php

namespace App\Services\Security;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Meters emailed sign-in codes per account: one request per cooldown window and a flood ceiling
 * over the hour, so a page refresh or repeated resend cannot turn into a mail flood.
 */
final class EmailOtpThrottle
{
    public const RESEND_SECONDS = 60;

    private const FLOOD_LIMIT = 10;

    private const FLOOD_WINDOW_SECONDS = 3600;

    public function cooldownAvailableIn(User $user): int
    {
        return max(0, RateLimiter::availableIn($this->cooldownKey($user)));
    }

    public function availableIn(User $user): int
    {
        $wait = $this->cooldownAvailableIn($user);
        if (RateLimiter::tooManyAttempts($this->floodKey($user), self::FLOOD_LIMIT)) {
            $wait = max($wait, RateLimiter::availableIn($this->floodKey($user)));
        }

        return max(0, $wait);
    }

    public function claim(User $user): bool
    {
        if ($this->availableIn($user) > 0) {
            return false;
        }
        $attempts = RateLimiter::hit($this->cooldownKey($user), self::RESEND_SECONDS);
        if ($attempts > 1) {
            return false;
        }
        RateLimiter::hit($this->floodKey($user), self::FLOOD_WINDOW_SECONDS);

        return true;
    }

    public function clear(User $user): void
    {
        RateLimiter::clear($this->cooldownKey($user));
        RateLimiter::clear($this->floodKey($user));
    }

    private function cooldownKey(User $user): string
    {
        return 'mfa-email-cooldown:'.$user->id;
    }

    private function floodKey(User $user): string
    {
        return 'mfa-email-flood:'.$user->id;
    }
}
