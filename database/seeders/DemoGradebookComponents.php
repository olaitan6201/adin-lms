<?php

namespace Database\Seeders;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentComponent;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\Gradebook;
use App\Services\Assessment\ComponentAllocation;
use App\Services\Assessment\ComponentPresets;

/**
 * The gradebook behind a demo course as its lecturer would set it: the five components at the
 * institutional percentages, the course's own assignment under the assignments component, one record for
 * each component marked with a single score, and the shares the pinned policy version carries for them.
 * The division runs through the service the product uses, so the sheet and the approved policy agree.
 */
final class DemoGradebookComponents
{
    public function configure(Gradebook $book, Assignment $assignment): void
    {
        AssessmentComponent::unguarded(function () use ($book, $assignment): void {
            foreach (ComponentPresets::all() as $position => $preset) {
                $this->component($book, $preset, $assignment, $position);
            }
        });
    }

    /**
     * One component and the record it marks. A single-score record takes the component's percentage as its
     * maximum, so the marks entered against it and the weight the sheet shows read the same.
     *
     * @param  array{key: string, title: string, kind: ItemKind, weight: string}  $preset
     */
    private function component(Gradebook $book, array $preset, Assignment $assignment, int $position): void
    {
        $component = AssessmentComponent::updateOrCreate(
            ['gradebook_id' => $book->id, 'title' => $preset['title']],
            ['weight_percent' => $preset['weight'], 'position' => $position],
        );

        $item = $preset['kind'] === ItemKind::Assignment
            ? $assignment->item
            : AssessmentItem::firstOrCreate([
                'gradebook_id' => $book->id,
                'title' => $preset['title'],
            ], [
                'kind' => $preset['kind'],
                'weight_percent' => $preset['weight'],
                'maximum_score' => $preset['weight'],
            ]);

        $item->forceFill(['component_id' => $component->id])->save();
        ComponentAllocation::split($book, $component);
    }
}
