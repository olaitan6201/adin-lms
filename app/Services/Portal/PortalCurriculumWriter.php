<?php

namespace App\Services\Portal;

use App\Enums\CurriculumCourseCategory;
use App\Enums\CurriculumRequirementMode;
use App\Enums\CurriculumStatus;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The plan a programme follows: one curriculum per pathway and every course it requires.
 *
 * The requirement view is a curriculum read one row per required course, so the plan itself is built from the
 * rows that name it. It is keyed on the legacy programme the roster importer resolves a department through, and
 * it carries the academic programme and pathway beside that key because the constraints between the two shapes
 * refuse a half-filled tuple. The portal publishes a single plan per programme with no version numbering of its
 * own, so the imported plan is number one and an officer's later revision stays a neighbour of it.
 *
 * A placement repeats the wording the catalogue pass gave the revision it points at, which is how the academic
 * core desk and the versioned copy are kept reading the same course. An approval is a named officer's act, so a
 * plan the feed creates arrives as a draft, a plan it finds already there keeps the status it was given, and a
 * plan an officer has reviewed or approved keeps the courses that plan was decided on. The academic tuple is
 * filled only where a plan is still waiting for one: a plan the registers already hold under another academic
 * programme carries no placements, because a course checked against it would be checked against a tuple that
 * record does not have.
 */
final class PortalCurriculumWriter
{
    /** The plan the import writes, the portal publishing no version numbering of its own. */
    public const int PLAN_VERSION = 1;

    /**
     * @param  array<string, string>  $pathways  the portal's pathway codes mapped to the records placed for them
     */
    public function write(PortalHydrationRun $run, PortalViewFeed $feed, array $pathways): void
    {
        $walk = function (PortalHydrationRun $run, PortalRow $row) use ($feed, $pathways): void {
            $code = $row->required('programme_code');
            $legacy = $feed->refer($run, $row, 'programmes', ['code' => $code]);
            $core = $feed->refer($run, $row, 'academic_programmes', ['code' => $code]);
            $pathway = $this->pathway($run, $row, $pathways);
            if ($legacy === null || $core === null || $pathway === null) {
                return;
            }

            $plan = $this->plan($run, $row, $legacy, $core, $pathway);
            if ($plan === null) {
                $run->refuse($row->label().': the plan it belongs to is not one this feed writes, so the requirement is left alone.');

                return;
            }

            $this->placement($run, $feed, $row, $plan, $core);
        };

        $feed->walk($run, 'programme_requirements', $walk);
        foreach (['curricula', 'curriculum_courses'] as $table) {
            $run->record($table);
        }
    }

    /**
     * @param  array<string, string>  $pathways
     */
    private function pathway(PortalHydrationRun $run, PortalRow $row, array $pathways): ?string
    {
        $code = $row->required('pathway_code');
        $id = $pathways[$code] ?? null;
        if ($id === null) {
            $run->refuse($row->label().': the plan belongs to pathway '.$code.', which the published pathways do not carry.');
        }

        return $id;
    }

    private function plan(PortalHydrationRun $run, PortalRow $row, string $legacy, string $core, string $pathway): ?string
    {
        $key = ['programme_id' => $legacy, 'version' => self::PLAN_VERSION];
        $held = $this->held($key);
        $attributes = ['academic_programme_id' => $core, 'academic_pathway_id' => $pathway];

        // A plan whose academic tuple is still empty is a gap this feed was asked to fill. One that already
        // names a programme belongs to the officer who set it, so the columns are guarded as parents: the
        // disagreement is reported and the row is left as the desk has it.
        $parents = $held?->academic_programme_id === null ? [] : array_keys($attributes);
        if ($held === null) {
            $attributes['status'] = CurriculumStatus::Draft->value;
            $parents[] = 'status';
        }

        $id = $run->place($row->view, 'curricula', $key, $attributes, $parents);

        // A plan the registers hold under another academic programme has no row for the composite key its
        // courses are checked against, so nothing is written under it.
        $disputed = $run->disputed('curricula', $key, 'academic_programme_id');

        return $id === null || $disputed ? null : $id;
    }

    /**
     * The plan the registers already hold for this programme, read as nothing when the programme is a preview
     * placeholder: a preview carries ids for records it never wrote, no register can hold a plan beneath one,
     * and a uuid column rejects the parameter rather than answering with no row.
     *
     * @param  array<string, mixed>  $key
     */
    private function held(array $key): ?stdClass
    {
        if (PortalHydrationValues::provisional($key)) {
            return null;
        }

        $stored = DB::table('curricula')->where($key)->lockForUpdate()->first(['academic_programme_id', 'status']);

        return $stored === null ? null : (object) $stored;
    }

    private function placement(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row, string $plan, string $core): void
    {
        if (! PortalHydrationValues::provisional(['id' => $plan])
            && DB::table('curricula')->where('id', $plan)->lockForUpdate()->value('status') !== CurriculumStatus::Draft->value) {
            $run->refuse($row->label().': the reviewed or approved plan keeps its assigned courses unchanged.');

            return;
        }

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

        $key = ['curriculum_id' => $plan, 'course_id' => $course];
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
     * Both shapes the LMS keeps for one placement: the academic tuple the constraints require, and the legacy
     * columns the registers that predate them still read. The wording the catalogue pass read for this unit rides
     * along so a chapter repeats the revision rather than the portal's row a second time, and text the feed
     * published nothing for is left out: a blank would read as an erasure of what an officer wrote on the plan.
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
