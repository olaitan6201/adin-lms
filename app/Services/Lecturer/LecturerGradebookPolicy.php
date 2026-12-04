<?php

namespace App\Services\Lecturer;

use App\Models\Gradebook;
use App\Models\GradeBoundary;
use App\Services\Admin\GradebookRows;
use App\Services\Assessment\DeskPoints;
use Brick\Math\BigDecimal;

/**
 * The weights, grade boundaries and rubric of the policy version the sheet is marked under. The
 * lecturer reads the same records the examination officer configured; nothing here is editable.
 */
final class LecturerGradebookPolicy
{
    public function __construct(private readonly GradebookRows $rows) {}

    /** @return array<string, mixed> */
    public function build(Gradebook $book): array
    {
        $weights = $this->rows->weights($book);

        return [
            'version' => $book->policy ? 'v'.$book->policy->version : 'No policy attached',
            'rounding' => $book->policy?->rounding_rule->value ?? '—',
            'total' => $weights['total'],
            'weights' => $weights['weights'],
            'boundaries' => $this->boundaries($book),
        ];
    }

    /** @return list<array{grade: string, range: string, points: string}> */
    private function boundaries(Gradebook $book): array
    {
        $boundaries = GradeBoundary::where('policy_id', $book->policy_id)
            ->orderByDesc('minimum_percent')
            ->get(['grade', 'minimum_percent'])
            ->values();

        return $boundaries->map(function (GradeBoundary $boundary, int $index) use ($boundaries): array {
            $top = $index === 0
                ? '100'
                : DeskPoints::show((string) BigDecimal::of((string) $boundaries[$index - 1]->minimum_percent)->minus(1));

            return [
                'grade' => $boundary->grade,
                'range' => DeskPoints::show((string) $boundary->minimum_percent).' - '.$top,
                // The band's position on this policy's own scale, highest band first, as the prototype columns it.
                'points' => (string) ($boundaries->count() - 1 - $index),
            ];
        })->all();
    }
}
