<?php

namespace App\Services\Lecturer;

use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * One mark cell of the uploaded score sheet: a blank or em dash means no change, a value must be a
 * number within the item ceiling and at most eight decimals, and a value equal to the recorded mark
 * is not a change. A rejected cell names its sheet row.
 */
final class LecturerScoreSheetCell
{
    private const ABSENT = '—';

    public function points(string $cell, string $title, string $maximum, int $line): ?string
    {
        $value = trim($cell);

        if ($value === '' || $value === self::ABSENT) {
            return null;
        }

        if (preg_match('/\A\d+(?:\.\d{1,8})?\z/', $value) !== 1) {
            $this->fail($line, "the {$title} value '{$value}' is not a number with at most eight decimals.");
        }

        if (BigDecimal::of($value)->isGreaterThan(BigDecimal::of($maximum))) {
            $this->fail($line, "the {$title} value {$value} is above the maximum of {$maximum}.");
        }

        return $value;
    }

    public function unchanged(string $points, string $recorded): bool
    {
        return $recorded !== self::ABSENT && BigDecimal::of($points)->isEqualTo(BigDecimal::of($recorded));
    }

    private function fail(int $line, string $message): never
    {
        throw ValidationException::withMessages(['sheet' => "Row {$line}: {$message}"]);
    }
}
