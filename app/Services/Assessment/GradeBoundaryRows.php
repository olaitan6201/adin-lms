<?php

namespace App\Services\Assessment;

use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * Reads and checks the A–F rows an examination officer submits. Rows are stored highest first,
 * must include zero, and a scale saved before points were editable keeps the positional 5…0
 * points it was displayed with.
 */
final class GradeBoundaryRows
{
    public const MAX_ROWS = 40;

    /**
     * @param  list<array{minimum: string, grade: string, points?: string|null}>  $rows
     * @return list<array{minimum: string, grade: string, points: string}>
     */
    public function normalise(array $rows): array
    {
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['boundaries' => 'Provide at most forty grade boundaries.']);
        }

        $boundaries = [];
        $coversZero = false;
        $seen = [];
        foreach ($rows as $row) {
            $minimum = BigDecimal::of((string) ($row['minimum'] ?? ''));
            $grade = trim((string) ($row['grade'] ?? ''));
            if ($minimum->isNegative() || $minimum->isGreaterThan(100)) {
                throw ValidationException::withMessages(['boundaries' => 'Every boundary must lie between 0 and 100.']);
            }

            $key = (string) $minimum->strippedOfTrailingZeros();
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['boundaries' => 'Every boundary must start at a different percentage.']);
            }

            $seen[$key] = true;

            if ($grade === '') {
                throw ValidationException::withMessages(['boundaries' => 'Every boundary needs a grade label.']);
            }

            $rawPoints = $row['points'] ?? null;
            $points = $rawPoints === null || $rawPoints === '' ? null : BigDecimal::of((string) $rawPoints);
            if ($points !== null && ($points->isNegative() || $points->isGreaterThan(100))) {
                throw ValidationException::withMessages(['boundaries' => 'Every grade point value must lie between 0 and 100.']);
            }

            $coversZero = $coversZero || $minimum->isZero();
            $boundaries[] = [
                'minimum' => (string) $minimum,
                'grade' => $grade,
                'points' => $points === null ? null : (string) $points,
            ];
        }

        if ($boundaries === [] || ! $coversZero) {
            throw ValidationException::withMessages(['boundaries' => 'Grade boundaries must include zero.']);
        }

        usort($boundaries, fn (array $left, array $right): int => BigDecimal::of($right['minimum'])->compareTo(BigDecimal::of($left['minimum'])));

        $lowest = count($boundaries) - 1;
        foreach ($boundaries as $index => $boundary) {
            if ($boundary['points'] === null) {
                $boundaries[$index]['points'] = (string) ($lowest - $index);
            }
        }

        return $boundaries;
    }
}
