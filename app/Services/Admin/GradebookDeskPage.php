<?php

namespace App\Services\Admin;

use App\Models\Gradebook;
use App\Models\GradeBoundary;
use App\Services\Assessment\DeskPoints;

/**
 * Admin gradebook desk payload: the selected course's grading policy, score sheet, standing and the
 * score change history, all read from the domain records.
 */
final class GradebookDeskPage
{
    public function __construct(
        private GradebookRows $rows,
        private GradebookHistory $history,
    ) {}

    /** @return array<string, mixed> */
    public function read(?Gradebook $book): array
    {
        $sheet = $book === null ? $this->rows->blank() : $this->rows->for($book);
        $weights = $book === null ? null : $this->rows->weights($book);

        return [
            'course' => $book === null ? null : $this->course($book),
            'policy' => $weights === null ? null : $this->policy($book, $weights),
            'columns' => $sheet['columns'],
            'rows' => $sheet['rows'],
            'counts' => $sheet['counts'],
            'history' => $book === null ? [] : $this->history->for($book),
            'routes' => $this->routes(),
        ];
    }

    /** @return array<string, string> */
    private function routes(): array
    {
        return [
            'page' => route('admin.gradebook', absolute: false),
            'offerings' => route('admin.gradebook.offerings', absolute: false),
        ];
    }

    /** @return array<string, string> */
    private function course(Gradebook $book): array
    {
        $offering = $book->offering;

        return [
            'id' => (string) $book->offering_id,
            'label' => $offering?->curriculumCourse?->course?->code ?? 'Course',
            'title' => $offering?->curriculumCourse?->title ?? 'Offering without a title',
            'reference' => (string) $offering?->external_offering_id,
            'session' => (string) $offering?->semester?->session?->label,
        ];
    }

    /**
     * Rounding and boundaries come from the policy version the results are computed under, while the
     * weights are the items the sheet is actually marked against.
     *
     * @param  array{total: string, weights: list<array<string, mixed>>}  $weights
     * @return array<string, mixed>
     */
    private function policy(Gradebook $book, array $weights): array
    {
        $policy = $book->policy;

        return [
            'version' => $policy ? 'v'.$policy->version : 'No policy attached',
            'rounding' => $policy?->rounding_rule->value ?? '—',
            'total' => $weights['total'],
            'weights' => $weights['weights'],
            'boundaries' => GradeBoundary::where('policy_id', $book->policy_id)
                ->orderByDesc('minimum_percent')
                ->get(['grade', 'minimum_percent'])
                ->map(fn (GradeBoundary $boundary): array => [
                    'grade' => $boundary->grade,
                    'minimum' => DeskPoints::show((string) $boundary->minimum_percent).'%',
                ])
                ->all(),
        ];
    }
}
