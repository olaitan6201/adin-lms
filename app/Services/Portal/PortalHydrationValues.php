<?php

namespace App\Services\Portal;

/**
 * How a portal value compares to the column it lands in, and how a natural key names a record.
 *
 * The feed publishes every value as the text its view selected, while the LMS returns what a column
 * actually holds — an integer for a position, an empty string for a nullable the driver chose to hand back.
 * Comparing those on their PHP types would report a change on every replay, so both sides are reduced to
 * trimmed text and an empty string counts as no value at all. That is what makes a second run of the same
 * extract read as silence rather than as work.
 */
final class PortalHydrationValues
{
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
        return self::text($stored) === self::text($wanted);
    }

    public static function text(mixed $value): ?string
    {
        $text = $value === null ? null : trim((string) $value);

        return $text === '' ? null : $text;
    }
}
