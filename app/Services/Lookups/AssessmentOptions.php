<?php

namespace App\Services\Lookups;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\Gradebook;
use App\Models\Offering;
use Illuminate\Database\Eloquent\Builder;

/**
 * Server-backed lookups for assessment references: the items an officer has not configured yet and
 * the offerings that already own a gradebook.
 */
final class AssessmentOptions
{
    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function assignmentItems(string $query, ?string $offeringId = null): array
    {
        return $this->deskItems(ItemKind::Assignment, 'assignments', $query, $this->one($offeringId));
    }

    /**
     * The configured assignments a marking queue can be narrowed to. Naming an offering keeps the
     * choice inside that course; without one the institution-wide desk searches every assignment.
     *
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function assignmentChoices(string $query, ?string $offeringId = null): array
    {
        return Assignment::query()
            ->when(
                $offeringId !== null,
                fn (Builder $builder) => $builder->whereHas(
                    'item.gradebook',
                    fn (Builder $gradebook) => $gradebook->where('offering_id', $offeringId),
                ),
            )
            ->where(function (Builder $builder) use ($query): void {
                $builder->whereHas('item', fn (Builder $item) => LikeSearch::contains($item, 'title', $query));
                $builder->orWhereHas(
                    'item.gradebook.offering.curriculumCourse.course',
                    fn (Builder $course) => LikeSearch::contains($course, 'code', $query),
                );
            })
            ->with([
                'item:id,title',
                'item.gradebook.offering:id,external_offering_id,curriculum_course_id',
                'item.gradebook.offering.curriculumCourse:id,title,course_id',
                'item.gradebook.offering.curriculumCourse.course:id,code',
            ])
            ->orderBy('due_at')
            ->limit(20)
            ->get()
            ->map(fn (Assignment $assignment): array => [
                'value' => $assignment->id,
                'label' => $assignment->item?->title ?? 'Assignment',
                'description' => collect([
                    $assignment->item?->gradebook?->offering?->curriculumCourse?->course?->code,
                    $assignment->due_at?->timezone(config('app.timezone'))->format('d M, H:i'),
                ])->filter()->implode(' · ') ?: null,
            ])
            ->all();
    }

    /**
     * The unconfigured examination items a desk may schedule. Naming offerings narrows the search to the
     * gradebooks of those courses; an empty list is nobody, so a lecturer without an allocation sees nothing.
     *
     * @param  list<string>|null  $offeringIds
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function examItems(string $query, ?array $offeringIds = null): array
    {
        return $this->deskItems(ItemKind::Exam, 'examinations', $query, $offeringIds);
    }

    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function gradebooks(string $query): array
    {
        return Gradebook::query()
            ->whereHas('offering', function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'external_offering_id', $query);
                $builder->orWhereHas(
                    'curriculumCourse',
                    fn (Builder $course) => LikeSearch::contains($course, 'title', $query),
                );
                $builder->orWhereHas(
                    'curriculumCourse.course',
                    fn (Builder $course) => LikeSearch::contains($course, 'code', $query),
                );
            })
            ->with([
                'offering:id,external_offering_id,curriculum_course_id,semester_id',
                'offering.curriculumCourse:id,title,course_id',
                'offering.curriculumCourse.course:id,code',
                'offering.semester:id,session_id,position',
                'offering.semester.session:id,label',
            ])
            ->orderBy('offering_id')
            ->limit(20)
            ->get()
            ->filter(fn (Gradebook $book): bool => $book->offering !== null)
            ->map(fn (Gradebook $book): array => [
                'value' => $book->offering_id,
                'label' => OfferingLabels::label($book->offering),
                'description' => $this->bookDescription($book->offering),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    private function bookDescription(Offering $offering): ?string
    {
        return trim(implode(' · ', array_filter([
            OfferingLabels::description($offering),
            $offering->external_offering_id ? 'Ref '.$offering->external_offering_id : null,
        ])), ' ·') ?: null;
    }

    /**
     * @return list<string>|null
     */
    private function one(?string $offeringId): ?array
    {
        return $offeringId === null ? null : [$offeringId];
    }

    /**
     * Naming offerings narrows the desk lookup to the items whose gradebook belongs to one of those courses.
     * A null list is the unbounded desk; an empty list is nobody.
     *
     * @param  list<string>|null  $offeringIds
     * @return list<array{value: string, label: string, description: string|null}>
     */
    private function deskItems(ItemKind $kind, string $settingsTable, string $query, ?array $offeringIds = null): array
    {
        return AssessmentItem::query()
            ->where('kind', $kind->value)
            ->when(
                $offeringIds !== null,
                fn (Builder $builder) => $builder->whereHas(
                    'gradebook',
                    fn (Builder $gradebook) => $gradebook->whereIn('offering_id', $offeringIds),
                ),
            )
            ->whereNotExists(fn ($builder) => $builder->selectRaw('1')
                ->from($settingsTable)
                ->whereColumn($settingsTable.'.item_id', 'assessment_items.id'))
            ->where(function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'title', $query);
                $builder->orWhereHas(
                    'gradebook.offering',
                    fn (Builder $offering) => LikeSearch::contains($offering, 'external_offering_id', $query),
                );
                $builder->orWhereHas(
                    'gradebook.offering.curriculumCourse.course',
                    fn (Builder $course) => LikeSearch::contains($course, 'code', $query),
                );
            })
            ->with([
                'gradebook.offering:id,external_offering_id,curriculum_course_id',
                'gradebook.offering.curriculumCourse:id,title,course_id',
                'gradebook.offering.curriculumCourse.course:id,code',
            ])
            ->orderBy('title')
            ->limit(20)
            ->get()
            ->map(fn (AssessmentItem $item): array => [
                'value' => $item->id,
                'label' => $item->title,
                'description' => collect([
                    $item->gradebook?->offering?->curriculumCourse?->course?->code,
                    $item->gradebook?->offering?->external_offering_id,
                ])->filter()->implode(' · ') ?: null,
            ])
            ->all();
    }
}
