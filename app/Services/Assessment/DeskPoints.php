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
}
