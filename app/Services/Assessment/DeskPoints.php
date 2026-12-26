<?php

namespace App\Services\Assessment;

/**
 * Displays stored score decimals without the fractional padding the server database keeps.
 */
final class DeskPoints
{
    public static function show(?string $points): string
    {
        if ($points === null || ! str_contains($points, '.')) {
            return $points ?? '0';
        }

        return rtrim(rtrim($points, '0'), '.') ?: '0';
    }

    /**
     * The total a set of stored point values adds up to, for a blueprint section that has no single column.
     *
     * @param  list<string>  $points
     */
    public static function total(array $points): string
    {
        $sum = 0.0;
        foreach ($points as $point) {
            $sum += (float) $point;
        }

        return self::show(sprintf('%.6F', $sum));
    }

    /**
     * A recorded marking trail, with its awards shown the way the desk shows every other mark.
     *
     * The snapshot stores the value the ledger held at that revision, and MySQL answers a decimal column with the
     * padding its scale keeps: the same award arrives as `3` on one server and `3.00000000` on another, printed
     * side by side with the marks above it that were shown. The stored trail is left exact — this reads it.
     *
     * The rows are written back over the key they came in on rather than beside it: an array union keeps the value
     * already held for a key both sides carry, so the padded rows would survive the read untouched.
     *
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    public static function showTrail(array $details): array
    {
        if (! isset($details['awards'])) {
            return $details;
        }

        return array_merge($details, ['awards' => array_map(self::showAward(...), $details['awards'])]);
    }

    /**
     * @param  array<string, mixed>  $award
     * @return array<string, mixed>
     */
    private static function showAward(array $award): array
    {
        foreach (['maximum', 'previous', 'points'] as $column) {
            if (isset($award[$column])) {
                $award[$column] = self::show((string) $award[$column]);
            }
        }

        return $award;
    }
}
