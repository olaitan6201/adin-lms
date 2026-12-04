<?php

namespace App\Services\Lecturer;

use App\Services\Assessment\DeskPoints;
use Brick\Math\BigDecimal;

/**
 * Turns stored grade boundaries into the band rows the prototype lists: highest band first, each
 * with the percent range it covers and its position on the policy's own point scale.
 */
final class GradeBandDisplay
{
    /**
     * @param  list<array{grade: string, minimum: string}>  $bands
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

            $rows[] = [
                'grade' => $band['grade'],
                'range' => DeskPoints::show($band['minimum']).' - '.$top,
                'points' => (string) ($count - 1 - $index),
            ];
        }

        return $rows;
    }
}
