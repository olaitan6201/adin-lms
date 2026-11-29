<?php

namespace App\Services\Assessment;

/**
 * Displays uploaded file sizes the way the desks read them, without the exact byte counts.
 */
final class DeskFiles
{
    public static function size(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1).' MB';
        }

        return max(1, (int) round($bytes / 1024)).' KB';
    }
}
