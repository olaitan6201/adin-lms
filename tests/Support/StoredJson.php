<?php

namespace Tests\Support;

/**
 * A stored JSON payload compared on its content rather than on the order the engine returned its keys.
 *
 * A payload written to a `jsonb` column comes back with its object keys sorted by length and then bytewise,
 * while the SQLite test engine returns them in the order they were written. Neither order is a promise the
 * platform makes or any surface reads, so an assertion that pins it fails on one engine for a payload that is
 * exactly right. Sorting the object keys before the comparison keeps every key, every value and every list
 * position under test, and drops only the ordering no reader depends on.
 */
final class StoredJson
{
    /**
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    public static function ordered(array $payload): array
    {
        ksort($payload);

        foreach ($payload as $key => $value) {
            if (is_array($value) && ! array_is_list($value)) {
                $payload[$key] = self::ordered($value);
            }
        }

        return $payload;
    }
}
