<?php

namespace App\Services\Portal;

/**
 * How a portal value compares to the column it lands in, and how a natural key names a record.
 *
 * The feed publishes every value as the text its view selected, while the LMS returns what a column
 * actually holds — an integer for a position, a bool where the engine has a real boolean, an empty string for
 * a nullable the driver chose to hand back. Comparing those on their PHP types would report a change on every
 * replay, so both sides are reduced to trimmed text and an empty string counts as no value at all. That is
 * what makes a second run of the same extract read as silence rather than as work.
 */
final class PortalHydrationValues
{
    /** The front of a preview identifier — a record the run carried forward without ever writing it. */
    public const string PENDING = 'pending:';

    /**
     * A natural key as one stable string, used both to cache a placed record and to name it in a receipt.
     *
     * @param  array<string, mixed>  $key
     */
    public static function key(array $key): string
    {
        return implode('/', array_map(static fn (mixed $value): string => (string) $value, $key));
    }

    /**
     * Whether a key names its parent by a preview placeholder. No register holds such a value, and a uuid
     * column rejects it as a lookup parameter rather than answering with nothing, so a record keyed on one
     * is read as absent instead of queried.
     *
     * @param  array<string, mixed>  $key
     */
    public static function provisional(array $key): bool
    {
        foreach ($key as $value) {
            if (self::pending($value)) {
                return true;
            }
        }

        return false;
    }

    /** Whether one value names a preview placeholder instead of a record a register holds. */
    public static function pending(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, self::PENDING);
    }

    /**
     * One record's identity across the whole run: its table and its natural key together.
     *
     * @param  array<string, mixed>  $key
     */
    public static function slot(string $table, array $key): string
    {
        return $table.'|'.self::key($key);
    }

    /**
     * Whether a column already holds what the portal says it should.
     */
    public static function same(mixed $stored, mixed $wanted): bool
    {
        $left = self::text($stored);
        $right = self::text($wanted);
        if ($left === $right) {
            return true;
        }

        return $left !== null && $right !== null && self::sameAmount($left, $right);
    }

    /**
     * Any stored value reduced to the text the feed publishes. A real boolean column answers with a PHP bool,
     * and false cast to text is an empty string — which this class reads as no value at all, so a stored flag
     * would disagree with the 0 written beside it on every load. The flag is reduced here instead, and a
     * column nobody has written stays no value.
     */
    public static function text(mixed $value): ?string
    {
        if (is_bool($value)) {
            $value = self::flag($value);
        }

        $text = $value === null ? null : trim((string) $value);

        return $text === '' ? null : $text;
    }

    /**
     * A portal flag as the 0 or 1 its target column holds. The answer is an integer rather than a PHP bool
     * because a false cast to text is an empty string, which this class reads as no value at all and would
     * report as a change on every replay.
     */
    public static function flag(?bool $value): int
    {
        return $value === true ? 1 : 0;
    }

    /**
     * The same amount written at another scale. A decimal column answers with the places its engine chose to
     * keep — MySQL returns the eight it stores, SQLite collapses the value to a whole number — and both are the
     * portal's three units. Only a value that is a number on both sides qualifies, and only one written with a
     * decimal point, so a code like 0100 keeps comparing as text and cannot be quietly called unchanged.
     */
    private static function sameAmount(string $left, string $right): bool
    {
        if (! is_numeric($left) || ! is_numeric($right)) {
            return false;
        }

        return (str_contains($left, '.') || str_contains($right, '.')) && (float) $left === (float) $right;
    }
}
