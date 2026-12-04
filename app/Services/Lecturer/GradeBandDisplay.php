<?php

namespace App\Services\Lecturer;

use App\Services\Assessment\DeskPoints;
use Brick\Math\BigDecimal;

/**
 * Turns stored grade boundaries into the band rows the prototype lists: highest band first, each
 * with the percent range it covers and the grade points the scale assigns it. Boundaries stored
 * before points were configurable fall back to their position on the scale.
 */
final class GradeBandDisplay
{
    /**
     * @param  list<array{grade: string, minimum: string, points?: string|null}>  $bands
     * @return list<array{grade: string, range: string, points: string}>
     */
    public function rows(array $bands): array
    {
        $count = count($bands);
        $rows = [];
        foreach ($bands as $index => $band) {
            $top = $index === 0
                ? '100'
                : DeskPoints::show((string) BigDecimal::of($bands[$index - 1]['minimum'])->minus(1));

            $points = $band['points'] ?? null;

            $rows[] = [
                'grade' => $band['grade'],
                'range' => DeskPoints::show($band['minimum']).' - '.$top,
                'points' => $points === null || $points === ''
                    ? (string) ($count - 1 - $index)
                    : DeskPoints::show((string) $points),
            ];
        }

        return $rows;
    }
}
