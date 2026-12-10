<?php

namespace App\Services\Portal;

use App\Enums\CurriculumStatus;

/**
 * The course catalogue: a unit and the first revision that describes it.
 *
 * The portal publishes a course once and puts its title, credit weight and level on the same row, while the
 * LMS keeps the bare unit in `courses` and the wording a person reads on a revision of it. The view carries no
 * revision numbering of its own, so every imported unit arrives as its first revision — the record the
 * curriculum pass later points a placement at, and the copy the academic core desk shows.
 *
 * Two values need a decision rather than a copy. A revision requires a description and the extract leaves that
 * column empty for every course, so the feed states the level and title the row does publish instead of
 * shipping a blank. A revision also carries an approval, which belongs to a named officer and never to an
 * import, so each one lands as a draft and its status is a parent the feed refuses to move: an approval given
 * on the curriculum desk survives the next load.
 */
final class PortalCatalogueWriter
{
    /** The revision an imported unit is described by, the portal publishing no numbering of its own. */
    public const int REVISION = 1;

    public function write(PortalHydrationRun $run, PortalViewFeed $feed): void
    {
        $feed->walk($run, 'courses', function (PortalHydrationRun $run, PortalRow $row) use ($feed): void {
            $department = $feed->refer($run, $row, 'departments', [
                'code' => $row->required('owning_department_code'),
            ]);
            if ($department === null) {
                return;
            }

            $course = $run->place(
                $row->view,
                'courses',
                ['code' => $row->required('course_code')],
                ['department_id' => $department],
                ['department_id'],
            );
            if ($course !== null) {
                $this->revision($run, $row, $course);
            }
        });

        foreach (['courses', 'course_revisions'] as $table) {
            $run->record($table);
        }
    }

    private function revision(PortalHydrationRun $run, PortalRow $row, string $course): void
    {
        $attributes = [
            'title' => $row->required('title'),
            'description' => $this->describe($row),
            'standard_units' => $row->required('credit_units'),
            'status' => CurriculumStatus::Draft->value,
        ];

        // A column the portal has no value for is left as the desk holds it rather than blanked over.
        $outcomes = $row->optional('learning_outcomes');
        if ($outcomes !== null) {
            $attributes['learning_outcomes'] = $outcomes;
        }

        $run->place(
            $row->view,
            'course_revisions',
            ['course_id' => $course, 'revision_number' => self::REVISION],
            $attributes,
            ['status'],
        );
    }

    /**
     * The description a course revision must carry, taken from the portal wherever it published one.
     */
    private function describe(PortalRow $row): string
    {
        return $row->optional('description')
            ?? 'Level '.$row->required('level_code').' study in '.$row->required('title').'.';
    }
}
