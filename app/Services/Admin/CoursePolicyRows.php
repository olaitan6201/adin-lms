<?php

namespace App\Services\Admin;

use App\Models\AssessmentItem;
use App\Models\Gradebook;
use App\Models\GradingPolicyItem;
use App\Services\Assessment\DeskPoints;
use App\Services\Assessment\PercentPoints;
use Illuminate\Database\Eloquent\Collection;

/**
 * The grading policy half of the course desk: the policy version the newest offering of the course
 * is marked against, with its weighted components. An offering without a gradebook has no policy.
 */
final class CoursePolicyRows
{
    /**
     * @param  list<string>  $offeringIds
     * @return array<string, mixed>|null
     */
    public function policy(array $offeringIds): ?array
    {
        if ($offeringIds === []) {
            return null;
        }

        $book = Gradebook::query()
            ->whereIn('offering_id', $offeringIds)
            ->with(['policy', 'offering.semester:id,position,starts_on,session_id'])
            ->orderBy('id')
            ->get(['id', 'offering_id', 'policy_id'])
            ->sortByDesc(fn (Gradebook $gradebook): string => (string) $gradebook->offering?->semester?->starts_on)
            ->first();

        if ($book === null || $book->policy === null) {
            return null;
        }

        $items = $this->items($book);

        return [
            'offering' => $book->offering?->external_offering_id ?? 'Offering without a reference',
            'name' => $book->policy->name,
            'version' => 'v'.$book->policy->version,
            'rounding' => $book->policy->rounding_rule->value,
            'total' => $items['total'],
            'items' => $items['items'],
        ];
    }

    /** @return array{total: string, items: list<array<string, mixed>>} */
    private function items(Gradebook $book): array
    {
        $rows = GradingPolicyItem::query()
            ->where('policy_id', $book->policy_id)
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'title', 'weight_percent', 'maximum_score', 'assessment_item_id']);
        $sources = AssessmentItem::query()
            ->whereIn('id', $rows->pluck('assessment_item_id')->unique()->all())
            ->get(['id', 'title', 'kind'])
            ->keyBy('id');

        return [
            'total' => PercentPoints::shown((string) $this->weight($rows)).'%',
            'items' => $rows
                ->map(fn (GradingPolicyItem $item): array => [
                    'id' => $item->id,
                    'component' => $item->title,
                    'source' => $sources->get($item->assessment_item_id)?->title,
                    'kind' => $sources->get($item->assessment_item_id)?->kind?->value,
                    'weight' => PercentPoints::shown((string) $item->weight_percent).'%',
                    'maximum' => DeskPoints::show((string) $item->maximum_score),
                ])
                ->all(),
        ];
    }

    private function weight(Collection $items): float
    {
        return $items->sum(fn (GradingPolicyItem $item): float => (float) $item->weight_percent);
    }
}
