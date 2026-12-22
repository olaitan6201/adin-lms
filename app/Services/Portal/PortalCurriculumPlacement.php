<?php

namespace App\Services\Portal;

use App\Enums\CurriculumCourseCategory;
use App\Enums\CurriculumRequirementMode;

/**
 * One published requirement become a course in a plan.
 *
 * The requirement view carries the wording a plan is read for — the category, the requirement mode, the units the
 * programme weights the course at, the term it sits in — beside references to the records those columns name.
 * {@see PortalCurriculumWriter} decides which plan a row belongs to and whether the feed may touch it; this class
 * decides what the row says once the plan has accepted it, which is where the values are weighed against the
 * columns they land in and a row that cannot be written is named rather than coerced.
 *
 * Both shapes the LMS keeps for one placement are filled here: the academic tuple the constraints require and the
 * legacy columns the registers that predate them still read.
 */
final class PortalCurriculumPlacement
{
    /**
     * Place the course this row requires in the plan it belongs to, reporting the row instead whenever a value it
     * publishes cannot reach a column the placement is keyed or ordered on.
     *
     * @param  array{id: string, status: string}  $plan
     */
    public function place(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row, array $plan, string $core): void
    {
        $level = $row->required('level_code');
        $course = $feed->refer($run, $row, 'courses', ['code' => $row->required('course_code')]);
        $number = $feed->refer($run, $row, 'academic_levels', ['label' => $level]);
        $stage = $feed->refer($run, $row, 'programme_levels', ['academic_programme_id' => $core, 'code' => $level]);
        if ($course === null || $number === null || $stage === null) {
            return;
        }

        $revision = ['course_id' => $course, 'revision_number' => PortalCatalogueWriter::REVISION];
        $revisionId = $feed->refer($run, $row, 'course_revisions', $revision);
        $requirement = $this->requirement($run, $row);
        if ($revisionId === null || $requirement === null) {
            return;
        }

        $key = ['curriculum_id' => $plan['id'], 'course_id' => $course];
        $attributes = $this->entries($row, $requirement, $revisionId, $number, $stage, $core, $run->written('course_revisions', $revision));
        $run->place($row->view, 'curriculum_courses', $key, $attributes);
    }

    /**
     * The category and the requirement mode are closed sets here, so a value the portal invents is reported
     * rather than written into a column every reader casts to an enum.
     *
     * @return array{0: CurriculumCourseCategory, 1: CurriculumRequirementMode}|null
     */
    private function requirement(PortalHydrationRun $run, PortalRow $row): ?array
    {
        $category = CurriculumCourseCategory::tryFrom($row->required('category'));
        $mode = CurriculumRequirementMode::tryFrom($row->required('requirement_mode'));
        if ($category === null || $mode === null) {
            $run->refuse($row->label().': the plan calls it '.$row->required('category').', which is not a category these registers hold.');

            return null;
        }

        return [$category, $mode];
    }

    /**
     * The wording the catalogue pass published for this unit rides along, which is how the academic core desk and
     * the versioned copy are kept reading the same course. Text the feed published nothing for is left out: a
     * blank reads as erasing an officer's note.
     *
     * @param  array{0: CurriculumCourseCategory, 1: CurriculumRequirementMode}  $requirement
     * @param  array<string, mixed>  $published
     * @return array<string, mixed>
     */
    private function entries(PortalRow $row, array $requirement, string $revisionId, string $number, string $stage, string $core, array $published): array
    {
        return [
            'credits' => $row->required('credit_units'),
            'semester_position' => (int) $row->required('semester_position'),
            'compulsory' => PortalHydrationValues::flag($row->boolean('is_compulsory')),
            'category' => $requirement[0]->value,
            'requirement_mode' => $requirement[1]->value,
            'level_id' => $number,
            'course_revision_id' => $revisionId,
            'academic_programme_id' => $core,
            'programme_level_id' => $stage,
        ] + array_filter(
            [
                'title' => $published['title'] ?? null,
                'description' => $published['description'] ?? null,
            ],
            fn (mixed $text): bool => is_string($text) && $text !== '',
        );
    }
}
