<?php

namespace App\Services\Assessment;

use App\Models\AssessmentComponent;
use App\Models\AssessmentItem;
use App\Models\Gradebook;
use App\Models\GradingPolicyItem;
use Brick\Math\BigDecimal;

/**
 * Re-shares one component's percentage across the items it covers, called whenever an assignment joins it.
 *
 * Splitting is the write half of ComponentWeights: the percentages the lecturer set are fixed there, and this
 * recomputes the item shares that add up to one component's weight. It lives apart because it is triggered by a
 * different event — an assignment arriving on a gradebook that was already configured — and because a component
 * with no assignment set yet has nothing here to share. See WeightShares for the arithmetic.
 */
final class ComponentAllocation
{
    /**
     * Re-share one component's percentage across the records it covers, called whenever an assignment joins
     * the component — whether or not its siblings were marked, since a course keeps setting assignments
     * until the gradebook is calculated. The live item and its snapshot under the book's current policy move
     * together, so the recorded result and the percentage the sheet shows cannot disagree.
     *
     * @return list<string> the item ids holding a share
     */
    public static function split(Gradebook $book, AssessmentComponent $component): array
    {
        $members = AssessmentItem::where('component_id', $component->id)->orderBy('id')->get();
        if ($members->isEmpty()) {
            return [];
        }

        $shares = WeightShares::distribute(
            BigDecimal::of((string) $component->weight_percent),
            $members->map(fn (AssessmentItem $item): string => ComponentWeights::maximum($item))->all(),
        );

        $position = (int) GradingPolicyItem::where('policy_id', $book->policy_id)->max('position') + 1;
        $booked = [];
        foreach ($members->values()->all() as $index => $item) {
            $item->forceFill(['weight_percent' => $shares[$index]])->save();
            $position = self::record($book->policy_id, $item, $shares[$index], $position);
            $booked[] = $item->id;
        }

        return $booked;
    }

    /**
     * The share the policy version holds for a member item. A member that joined after the policy was
     * written has no row yet and takes the next position; an existing row keeps its own because a
     * component's percentage was approved once and only its division changes here. That division follows
     * the records the course actually has, so a share can move when an assignment joins later; the result
     * that counts is the one computed from these rows when the gradebook is calculated. The snapshot
     * models are append-only, so the share is written at query level instead of through the record.
     */
    private static function record(string $policyId, AssessmentItem $item, string $share, int $position): int
    {
        $recorded = GradingPolicyItem::where('policy_id', $policyId)
            ->where('assessment_item_id', $item->id)
            ->first();

        if ($recorded === null) {
            GradingPolicyItem::forceCreate([
                'policy_id' => $policyId,
                'assessment_item_id' => $item->id,
                'position' => $position,
                'title' => $item->title,
                'kind' => $item->kind->value,
                'weight_percent' => $share,
                'maximum_score' => ComponentWeights::maximum($item),
                'rubric' => is_array($item->rubric) ? $item->rubric : ['guide' => ''],
            ]);

            return $position + 1;
        }

        GradingPolicyItem::whereKey($recorded->id)->update(['weight_percent' => $share]);

        return $position;
    }
}
