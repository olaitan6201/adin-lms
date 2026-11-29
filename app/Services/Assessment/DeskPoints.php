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
}
