<?php

namespace App\Services\Lecturer;

use App\Models\AssessmentComponent;
use App\Models\Gradebook;
use App\Services\Admin\GradebookRows;
use App\Services\Assessment\ComponentReserve;
use App\Services\Assessment\DeskPoints;
use App\Services\Assessment\GradeBands;
use Illuminate\Support\Collection;

/**
 * The weights, grade boundaries and rubric of the policy version the sheet is marked under. Everything
 * here is read from stored records, so the lecturer sees the policy rather than another copy of it.
 * Items grouped under the lecturer's own component read as one row holding the component's percentage,
 * with the number of records it aggregates, and a component still waiting for its first record reads as
 * reserved. A policy pinned to admission sets lists the bands each set is graded on.
 */
final class LecturerGradebookPolicy
{
    public function __construct(
        private readonly GradebookRows $rows,
        private readonly GradeBandDisplay $display,
        private readonly GradeBands $bands,
    ) {}

    /** @return array<string, mixed> */
    public function build(Gradebook $book): array
    {
        $weights = ComponentReserve::merge($book, $this->rows->weights($book));

        return [
            'version' => $book->policy ? 'v'.$book->policy->version : 'No policy attached',
            'rounding' => $book->policy?->rounding_rule->value ?? '—',
            'total' => $weights['total'],
            'weights' => $this->grouped($book, $weights['weights']),
            'boundaries' => $this->boundaries($book),
            'sets' => $this->sets($book),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $weights
     * @return list<array<string, mixed>>
     */
    private function grouped(Gradebook $book, array $weights): array
    {
        $components = AssessmentComponent::where('gradebook_id', $book->id)->orderBy('position')->get();
        if ($components->isEmpty()) {
            return $weights;
        }

        $rows = Collection::make($weights);
        $grouped = $components->map(function (AssessmentComponent $component) use ($rows): ?array {
            $members = $rows->where('component', $component->id)->values();
            if ($members->isEmpty()) {
                return null;
            }

            $reserved = $members->first();
            if ($members->count() === 1 && ($reserved['reserved'] ?? false) === true) {
                return $reserved;
            }

            $maxima = $members->pluck('maximum')->unique()->values();

            return [
                'item' => $component->title,
                'kind' => (string) $members->first()['kind'],
                'weight' => DeskPoints::show((string) $component->weight_percent).'%',
                'maximum' => $maxima->count() === 1 ? (string) $maxima->first() : $maxima->first().'-'.$maxima->last(),
                'members' => $members->count(),
                'criteria' => $members->flatMap(fn (array $member): array => $member['criteria'])->values()->all(),
            ];
        })->filter()->values();

        $standalone = $rows->whereNull('component')->values();

        return [...$grouped->all(), ...$standalone->all()];
    }

    /** @return list<array{grade: string, range: string, points: string}> */
    private function boundaries(Gradebook $book): array
    {
        return $this->display->rows($this->bands->rows($book->policy_id, null, true));
    }

    /**
     * @return list<array{
     *     id: string,
     *     code: string,
     *     label: string,
     *     version: ?int,
     *     bands: list<array{grade: string, range: string, points: string}>
     * }>
     */
    private function sets(Gradebook $book): array
    {
        return array_map(fn (array $set): array => [
            'id' => $set['id'],
            'code' => $set['code'],
            'label' => $set['label'],
            'version' => $set['version'],
            'bands' => $this->display->rows($set['bands']),
        ], $this->bands->grouped($book->policy));
    }
}
