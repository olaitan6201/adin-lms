<?php

namespace Tests\Support;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\Gradebook;
use App\Models\GradingPolicyItem;
use App\Services\Assessment\DeskPoints;
use Brick\Math\BigDecimal;

/**
 * The lecturer's component setup as the tests write it: the five prototype percentages, and the course's
 * own assignment records appearing one by one afterwards. The shares are read back from the policy
 * snapshot because a result and the weight the sheet shows must not be able to disagree.
 */
trait BuildsComponentSetup
{
    /** @return array{components: list<array<string, mixed>>} */
    private function fullSetup(): array
    {
        return ['components' => [
            ['key' => 'assignment', 'weight' => '20'],
            ['key' => 'attendance', 'weight' => '10'],
            ['key' => 'manual', 'weight' => '20'],
            ['key' => 'continuous', 'weight' => '10'],
            ['key' => 'exam', 'weight' => '40'],
        ]];
    }

    /** The lecturer setting a real assignment on the course, which is where an assignment is created. */
    private function setAssignment(string $title, string $maximum): void
    {
        $item = AssessmentItem::forceCreate([
            'gradebook_id' => Gradebook::sole()->id,
            'title' => $title,
            'kind' => ItemKind::Assignment,
            'weight_percent' => 0,
            'maximum_score' => $maximum,
        ]);

        $this->as($this->marker)->post("/assessment-items/{$item->id}/assignment", [
            'title' => $title,
            'instructions' => 'Answer every question in the problem set.',
            'opens_at' => now()->subDay()->format('Y-m-d H:i:s'),
            'due_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'closes_at' => now()->addDays(3)->format('Y-m-d H:i:s'),
            'formats' => ['pdf'],
            'max_bytes' => 1048576,
        ])->assertSessionHasNoErrors();
    }

    /**
     * The shares the current policy version records for the named items.
     *
     * @param  list<string>  $titles
     * @return list<string>
     */
    private function snapshotShares(array $titles): array
    {
        return GradingPolicyItem::where('policy_id', Gradebook::sole()->policy_id)
            ->whereIn('title', $titles)
            ->orderBy('position')
            ->pluck('weight_percent')
            ->map(fn (string $weight): string => DeskPoints::show($weight))
            ->values()
            ->all();
    }

    /** The percentages the current policy version records altogether. */
    private function snapshotTotal(): string
    {
        $total = BigDecimal::zero();
        foreach (GradingPolicyItem::where('policy_id', Gradebook::sole()->policy_id)->pluck('weight_percent') as $weight) {
            $total = $total->plus((string) $weight);
        }

        return DeskPoints::show((string) $total->strippedOfTrailingZeros());
    }

    /** @return array<string, mixed> */
    private function lecturerPolicy(): array
    {
        $props = $this->as($this->marker)->get("/lecturer/gradebook/{$this->offering->id}")
            ->assertOk()
            ->inertiaProps();

        return $props['policy'];
    }
}
