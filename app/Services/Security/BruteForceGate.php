<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * The door that counts rejected credential attempts, bucketed by what is being attacked.
 *
 * A route throttle written as `throttle:6,1` counts the visitor — an address, while the guest has no account to
 * count. That is the wrong question for a credential door, and answering it alone is wrong in the other direction:
 * six wrong passwords against one mailbox is a guesser and must be stopped, while sixty students in one hostel
 * mistyping their own passwords is a Tuesday and must not be. So every door spends two allowances. The tight one
 * belongs to the thing being guessed at, and refuses a seventh attempt on that mailbox. The loose one belongs to the
 * address, and refuses a spray that walks through a list of mailboxes. A door with only the tight bucket lets one
 * address try six times against every account in the institution; a door with only the loose bucket is the hostel
 * lockout this replaced.
 *
 * An accepted credential forgives both, so a mistyped password costs a mistyped password rather than a minute of the
 * real one. Route middleware cannot do either: its inline key comes from the request alone, and clearing a named
 * limiter after success means recomputing the hashed key the middleware built.
 */
final class BruteForceGate
{
    /** Attempts against one mailbox, address or invitation inside a minute. */
    private const TARGET_ATTEMPTS = 6;

    /** Attempts from one address across every target, wide enough for a lab that all mistyped at once. */
    private const ADDRESS_ATTEMPTS = 30;

    private const DECAY_SECONDS = 60;

    /**
     * The two allowances one rejected attempt spends: the target the person was guessing at, and where they stood.
     *
     * `$target` names what is under attack — a mailbox, a signed invitation, an account's authenticator window — so
     * the tight bucket cannot be moved between targets to buy a fresh allowance.
     *
     * @return list<array{0: string, 1: int}>
     */
    public static function doors(string $target, string $address): array
    {
        return [
            [self::key($target, $address), self::TARGET_ATTEMPTS],
            [self::key('address', $address), self::ADDRESS_ATTEMPTS],
        ];
    }

    /**
     * Refuse the attempt while any allowance is spent, naming the moment the last one opens again.
     *
     * @param  list<array{0: string, 1: int}>  $doors
     */
    public function ensureFree(string $field, string $what, array ...$doors): void
    {
        $wait = 0;

        foreach ($doors as [$key, $attempts]) {
            if (RateLimiter::tooManyAttempts($key, $attempts)) {
                $wait = max($wait, RateLimiter::availableIn($key));
            }
        }

        if ($wait === 0) {
            return;
        }

        throw ValidationException::withMessages([$field => $this->refusal($what, $wait)]);
    }

    /**
     * @param  list<array{0: string, 1: int}>  $doors
     */
    public function strike(array ...$doors): void
    {
        foreach ($doors as [$key]) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
        }
    }

    /**
     * Forgive the allowances once a credential has been accepted, so an earlier slip cannot bar the rightful owner.
     *
     * @param  list<array{0: string, 1: int}>  $doors
     */
    public function clear(array ...$doors): void
    {
        foreach ($doors as [$key]) {
            RateLimiter::clear($key);
        }
    }

    /**
     * A bucket name that case and stray space cannot split into two allowances.
     */
    private static function key(string ...$parts): string
    {
        return implode('|', array_map(static fn (string $part): string => mb_strtolower(trim($part)), $parts));
    }

    private function refusal(string $what, int $seconds): string
    {
        $minutes = intdiv($seconds, 60);

        if ($minutes < 1) {
            return "Too many $what attempts. Try again in $seconds seconds.";
        }

        return "Too many $what attempts. Try again in $minutes minute".($minutes === 1 ? '' : 's').'.';
    }
}
