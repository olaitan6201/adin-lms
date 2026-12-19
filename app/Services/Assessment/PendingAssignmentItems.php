<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\Offering;
use Illuminate\Database\Eloquent\Builder;

/**
 * The assignment items a desk has opened but not configured yet: no `assignments` row, so the desk still
 * owes them instructions and a submission window. Naming an offering keeps the read inside that course;
 * without one the institution-wide desk reads every course and each row names the course it belongs to.
 * The numbers come through DeskPoints so a desk never prints the padding the server database keeps.
 */
final class PendingAssignmentItems
{
    /** @return list<array<string, mixed>> */
    public function read(?Offering $offering = null): array
    {
        $scoped = $offering !== null;

        return AssessmentItem::query()
            ->where('kind', ItemKind::Assignment->value)
            ->when(
                $scoped,
                fn (Builder $query) => $query->whereHas(
                    'gradebook',
                    fn (Builder $gradebook) => $gradebook->where('offering_id', $offering->id),
                ),
            )
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('assignments')
                ->whereColumn('assignments.item_id', 'assessment_items.id'))
            ->when(
                ! $scoped,
                fn (Builder $query) => $query->with([
                    'gradebook.offering:id,external_offering_id,curriculum_course_id',
                    'gradebook.offering.curriculumCourse:id,title,course_id',
                    'gradebook.offering.curriculumCourse.course:id,code',
                ]),
            )
            ->orderBy('id')
            ->get()
            ->map(fn (AssessmentItem $item): array => $this->row($item, $scoped))
            ->all();
    }

    /** @return array<string, mixed> */
    private function row(AssessmentItem $item, bool $scoped): array
    {
        $row = [
            'id' => $item->id,
            'title' => $item->title,
            'maximum' => DeskPoints::show((string) $item->maximum_score),
            'weight' => PercentPoints::shown((string) $item->weight_percent),
            'settings' => route('assessment.assignment.create', ['item' => $item->id], absolute: false),
        ];

        if ($scoped) {
            return $row;
        }

        $row['course'] = $item->gradebook?->offering?->curriculumCourse?->course?->code ?? 'No course code';

        return $row;
    }
}
