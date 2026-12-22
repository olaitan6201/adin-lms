<?php

namespace App\Services\Portal;

use App\Enums\CurriculumCourseCategory;
use App\Enums\CurriculumStatus;
use Illuminate\Support\Facades\DB;

/**
 * The course catalogue: a unit and the first revision that describes it.
 *
 * The portal publishes a course once and puts its title, credit weight and level on the same row, while the
 * LMS keeps the bare unit in `courses` and the wording a person reads on a revision of it. The view carries no
 * revision numbering of its own, so every imported unit arrives as its first revision — the record the
 * curriculum pass later points a placement at, and the copy the academic core desk shows.
 *
 * Two columns the register asks for are not the portal's to answer. A revision requires a description, and the
 * extract carries one for some units only: a unit seen for the first time is placed blank for the course desk to
 * write, because prose the feed built out of a title and a level would reach an officer as the institution's own
 * words. A revision also carries an approval, which belongs to a named officer and never to an import, so each
 * one lands as a draft and its status is a parent the feed refuses to move: an approval given on the curriculum
 * desk survives the next load, wording and all. Where the portal does publish text, the load corrects it — and
 * where it publishes nothing, what the desk holds stands.
 *
 * Ownership is the third decision, and it splits on whether the portal can answer it. Most units are taught by
 * the department that owns them, so that department is a parent the feed reports rather than moves. A unit
 * several programmes carry as general studies has no such owner in the extract: the view answers with
 * whichever requiring department sorts first, which is one school's answer to every school's question. An
 * installation that keeps a real record for general studies names its code in `portal.general_studies_department`,
 * and the shared units are carried by that record instead. The feed never creates the record, and a name that
 * no department holds is reported as a gap on the structure desk rather than filled in with a guess.
 */
final class PortalCatalogueWriter
{
    /** The revision an imported unit is described by, the portal publishing no numbering of its own. */
    public const int REVISION = 1;

    public function __construct(private readonly PortalReader $reader) {}

    public function write(PortalHydrationRun $run, PortalViewFeed $feed): void
    {
        $shared = $this->sharedUnits();
        $carrier = $this->carrier($run, $shared);

        $feed->walk($run, 'courses', function (PortalHydrationRun $run, PortalRow $row) use ($feed, $shared, $carrier): void {
            // The weight is asked for before the unit is placed because both records come from this row: a course
            // landed without its revision is a unit the course desk cannot read or approve.
            $units = $run->units($row, 'credit_units');
            if ($units === null) {
                return;
            }

            $unit = isset($shared[$row->required('course_code')]) && $carrier !== null;
            if ($unit) {
                $department = $carrier;
            } else {
                $department = $feed->refer($run, $row, 'departments', ['code' => $row->required('owning_department_code')]);
            }

            if ($department === null) {
                return;
            }

            // A shared unit has no owner to defend: the record that carries it is the decision being made.
            $parents = $unit ? [] : ['department_id'];
            $course = $run->place(
                $row->view,
                'courses',
                ['code' => $row->required('course_code')],
                ['department_id' => $department],
                $parents,
            );
            if ($course !== null) {
                $this->revision($run, $row, $course, $units);
            }
        });

        foreach (['courses', 'course_revisions'] as $table) {
            $run->record($table);
        }
    }

    /**
     * Each unit the institution carries as general studies for more than one programme. No course row says
     * this: the extract holds one owning department per unit, so the answer lives with the programmes that
     * share it. Nothing is read for an installation that has no record to carry them.
     *
     * @return array<string, list<string>> the course codes shared, each mapped to the programmes claiming it
     */
    private function sharedUnits(): array
    {
        if (config('portal.general_studies_department') === null) {
            return [];
        }

        $claimants = [];
        foreach ($this->reader->rows('programme_requirements') as $row) {
            if ($row->optional('category') !== CurriculumCourseCategory::GeneralStudies->value) {
                continue;
            }

            $claimants[$row->required('course_code')][] = $row->required('programme_code');
        }

        return array_filter($claimants, fn (array $programmes): bool => count(array_unique($programmes)) > 1);
    }

    /**
     * The record named to carry the shared units, reported as a gap when these registers do not hold one.
     *
     * @param  array<string, list<string>>  $shared
     */
    private function carrier(PortalHydrationRun $run, array $shared): ?string
    {
        $code = config('portal.general_studies_department');
        if ($code === null || $shared === []) {
            return null;
        }

        $carrier = $run->id('departments', ['code' => (string) $code]);
        if ($carrier === null) {
            $run->refuse('General studies: '.$code.' is not a department these registers hold, so the shared units have no owner to carry them.');
        }

        return $carrier;
    }

    private function revision(PortalHydrationRun $run, PortalRow $row, string $course, string $units): void
    {
        $key = ['course_id' => $course, 'revision_number' => self::REVISION];
        $arriving = $this->arriving($key);
        $description = PortalHydrationValues::text($row->optional('description'));
        $outcomes = PortalHydrationValues::text($row->optional('learning_outcomes'));

        $attributes = [
            'title' => $row->required('title'),
            'standard_units' => $units,
            'status' => CurriculumStatus::Draft->value,
        ];

        // The register asks every revision for a description and the extract carries one for some units only. A
        // unit seen for the first time is placed blank for the course desk to write; a load with no text leaves an
        // officer's copy standing rather than blanking it over. Prose the feed made up out of a title and a level
        // would reach an officer as the institution's own words.
        if ($arriving || $description !== null) {
            $attributes['description'] = $description ?? '';
        }

        if ($outcomes !== null) {
            $attributes['learning_outcomes'] = $outcomes;
        }

        $run->place($row->view, 'course_revisions', $key, $attributes, ['status']);
    }

    /**
     * Whether these registers have never held this revision, which decides which columns a first landing carries.
     * The register is read directly because a lookup through the run remembers the row as placed, and the load
     * would then have nothing left to write.
     *
     * @param  array<string, mixed>  $key
     */
    private function arriving(array $key): bool
    {
        return PortalHydrationValues::provisional($key)
            || ! DB::table('course_revisions')->where($key)->exists();
    }
}
