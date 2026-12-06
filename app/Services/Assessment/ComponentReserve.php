<?php

namespace App\Services\Assessment;

use App\Models\AssessmentComponent;
use App\Models\AssessmentItem;
use App\Models\Gradebook;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * The percentage a lecturer enabled for a component that has no record carrying it yet.
 *
 * A component's members are the records the course owns, so enabling the assignments component before
 * the first assignment is set leaves its percentage with nothing to share it between. The desks report
 * the reserve beside the weighted items so the approved policy still reads as one hundred percent; the
 * row disappears once ComponentWeights::split() gives a real record its share.
 */
final class ComponentReserve
{
    /**
     * @param  array{total: string, weights: list<array<string, mixed>>}  $weights
     * @return array{total: string, weights: list<array<string, mixed>>}
     */
    public static function merge(Gradebook $book, array $weights): array
    {
        $held = self::held($book);
        if ($held->isEmpty()) {
            return $weights;
        }

        $total = BigDecimal::of(rtrim($weights['total'], '%'));
        $rows = $held->map(fn (AssessmentComponent $component): array => self::row($component))->all();
        foreach ($held as $component) {
            $total = $total->plus((string) $component->weight_percent);
        }

        return [
            'total' => DeskPoints::show((string) $total->strippedOfTrailingZeros()).'%',
            'weights' => [...$weights['weights'], ...$rows],
        ];
    }

    /**
     * @return array<string, mixed> a weight row shaped like the ones the gradebook sheets list
     */
    private static function row(AssessmentComponent $component): array
    {
        $preset = ComponentPresets::findByTitle($component->title);

        return [
            'id' => '',
            'component' => (string) $component->id,
            'item' => $component->title,
            'kind' => $preset === null ? '' : $preset['kind']->value,
            'weight' => DeskPoints::show((string) $component->weight_percent).'%',
            'maximum' => '—',
            'criteria' => [],
            'reserved' => true,
        ];
    }

    /** @return Collection<int, AssessmentComponent> */
    private static function held(Gradebook $book): Collection
    {
        $carried = AssessmentItem::where('gradebook_id', $book->id)->whereNotNull('component_id')
            ->pluck('component_id')->unique()->all();

        return AssessmentComponent::where('gradebook_id', $book->id)->orderBy('position')->get()
            ->reject(fn (AssessmentComponent $component): bool => in_array($component->id, $carried, true))
            ->values();
    }
}
