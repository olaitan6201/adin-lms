<?php

namespace App\Services\Lecturer;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentComponent;
use App\Models\AssessmentItem;
use App\Models\Gradebook;
use App\Services\Assessment\ComponentPresets;
use App\Services\Assessment\DeskPoints;
use App\Services\Assessment\GradeBands;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * The components, grade boundaries and rubric of the policy version the sheet is marked under. Everything
 * here is read from stored records, so the lecturer sees the policy rather than another copy of it.
 *
 * The five components the lecturer chooses between are always listed, each with the percentage fixed for
 * it and the course records that share it. A gradebook weighted record by record reads through the same
 * five tiles: the records of one kind carry that component's percentage between them. A policy pinned to
 * admission sets lists the bands each set is graded on.
 */
final class LecturerGradebookPolicy
{
    public function __construct(
        private readonly GradeBandDisplay $display,
        private readonly GradeBands $bands,
    ) {}

    /** @return array<string, mixed> */
    public function build(Gradebook $book): array
    {
        $items = AssessmentItem::where('gradebook_id', $book->id)->orderBy('id')->get();
        $saved = AssessmentComponent::where('gradebook_id', $book->id)->get()->keyBy('title');
        $components = array_map(
            fn (array $preset): array => $this->component($preset, $saved->get($preset['title']), $items),
            ComponentPresets::all(),
        );

        return [
            'version' => $book->policy ? 'v'.$book->policy->version : 'No policy attached',
            'rounding' => $book->policy?->rounding_rule->value ?? '—',
            'total' => $this->total($components),
            'components' => $components,
            'boundaries' => $this->boundaries($book),
            'sets' => $this->sets($book),
        ];
    }

    /**
     * @param  array{key: string, title: string, kind: ItemKind, weight: string}  $preset
     * @param  Collection<string, AssessmentItem>  $items
     * @return array<string, mixed>
     */
    private function component(array $preset, ?AssessmentComponent $saved, Collection $items): array
    {
        $members = $items->where('kind', $preset['kind']);

        return [
            'key' => $preset['key'],
            'title' => $preset['title'],
            'enabled' => $saved !== null || $members->isNotEmpty(),
            'weight' => $saved === null
                ? $this->share($members)
                : DeskPoints::show((string) $saved->weight_percent),
            'members' => $members->map(fn (AssessmentItem $item): array => [
                'title' => $item->title,
                'maximum' => DeskPoints::show((string) $item->maximum_score),
            ])->values()->all(),
            'criteria' => $this->criteria($members),
        ];
    }

    /** The percentage the records of one kind carry between them. */
    private function share(Collection $members): string
    {
        $total = BigDecimal::zero();
        foreach ($members as $item) {
            $total = $total->plus((string) $item->weight_percent);
        }

        return DeskPoints::show((string) $total->strippedOfTrailingZeros());
    }

    /**
     * @param  Collection<string, AssessmentItem>  $members
     * @return list<array{title: string, marks: string, levels: string}>
     */
    private function criteria(Collection $members): array
    {
        return $members->flatMap(function (AssessmentItem $item): array {
            return collect($item->rubric['criteria'] ?? [])->map(fn (array $criterion): array => [
                'title' => $criterion['title'],
                'marks' => $this->highest($criterion),
                'levels' => (string) count($criterion['levels'] ?? []),
            ])->all();
        })->values()->all();
    }

    /** @param array<string, mixed> $criterion */
    private function highest(array $criterion): string
    {
        $points = collect($criterion['levels'] ?? [])->map(fn (array $level): float => (float) $level['points']);

        return DeskPoints::show((string) ($points->max() ?? 0));
    }

    /** @param list<array<string, mixed>> $components */
    private function total(array $components): string
    {
        $total = BigDecimal::zero();
        foreach ($components as $component) {
            if ($component['enabled'] === true) {
                $total = $total->plus((string) $component['weight']);
            }
        }

        return DeskPoints::show((string) $total->strippedOfTrailingZeros()).'%';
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
