<?php

namespace App\Services\Academics;

use App\Enums\CurriculumStatus;
use App\Enums\PathwayCurriculumAuditAction;
use App\Models\AuditLog;
use App\Models\CourseOutcome;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\ProgrammeOutcome;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes the outcome statements a curriculum version promises, on the draft the editor owns.
 *
 * A statement belongs to the definition rather than to a judgement about it: it says what the plan undertakes to
 * deliver, which is the same act as assigning a course. So these writes sit behind the editor's gate and are
 * refused once the version has left Draft — an approved version is the record offerings cite, and it is revised
 * by forking, which carries the statements across.
 *
 * Unlike the course list, a version the institutional feed wrote stays open here. `portal:hydrate` places
 * `curricula` and `curriculum_courses` rows and never touches the outcome tables, so a statement written against a
 * feed-placed course survives every pass, and without that door a plan the institution received could never be
 * mapped for coverage by the doors that already admit it.
 */
final class OutcomeStatementEditing
{
    /**
     * Adds an outcome the programme as a whole undertakes.
     *
     * @param  array<string, string>  $data
     */
    public function addProgramme(Curriculum $version, array $data, User $actor): ProgrammeOutcome
    {
        return DB::transaction(function () use ($version, $data, $actor): ProgrammeOutcome {
            $open = $this->drafting($version);
            $outcome = ProgrammeOutcome::forceCreate([
                'curriculum_id' => $open->id,
                'statement' => $data['statement'],
            ]);
            $this->audit($actor, $outcome, PathwayCurriculumAuditAction::ProgrammeOutcomeAdded, [
                'statement' => $outcome->statement,
            ]);

            return $outcome;
        });
    }

    /**
     * Adds an outcome of one course the version carries.
     *
     * @param  array<string, string>  $data
     */
    public function addCourse(Curriculum $version, CurriculumCourse $entry, array $data, User $actor): CourseOutcome
    {
        return DB::transaction(function () use ($version, $entry, $data, $actor): CourseOutcome {
            $open = $this->drafting($version);
            $course = CurriculumCourse::lockForUpdate()->findOrFail($entry->id);
            if ($course->curriculum_id !== $open->id) {
                $this->refuse('entry', 'This course belongs to another curriculum version.');
            }

            $outcome = CourseOutcome::forceCreate([
                'curriculum_course_id' => $course->id,
                'statement' => $data['statement'],
            ]);
            $this->audit($actor, $outcome, PathwayCurriculumAuditAction::CourseOutcomeAdded, [
                'statement' => $outcome->statement,
            ]);

            return $outcome;
        });
    }

    /**
     * Revises what the programme undertakes, leaving every mapping that cites it in place.
     *
     * @param  array<string, string>  $data
     */
    public function reviseProgramme(Curriculum $version, ProgrammeOutcome $outcome, array $data, User $actor): ProgrammeOutcome
    {
        return DB::transaction(function () use ($version, $outcome, $data, $actor): ProgrammeOutcome {
            $open = $this->drafting($version);
            $held = ProgrammeOutcome::lockForUpdate()->findOrFail($outcome->id);
            if ($held->curriculum_id !== $open->id) {
                $this->refuse('outcome', 'That programme outcome belongs to another version.');
            }
            $this->rewrite($held, $data['statement'], $actor, PathwayCurriculumAuditAction::ProgrammeOutcomeRevised);

            return $held;
        });
    }

    /**
     * Revises what one course undertakes, leaving its entry and every mapping that cites it in place.
     *
     * @param  array<string, string>  $data
     */
    public function reviseCourse(Curriculum $version, CourseOutcome $outcome, array $data, User $actor): CourseOutcome
    {
        return DB::transaction(function () use ($version, $outcome, $data, $actor): CourseOutcome {
            $held = $this->withinVersion($this->drafting($version), $outcome);
            $this->rewrite($held, $data['statement'], $actor, PathwayCurriculumAuditAction::CourseOutcomeRevised);

            return $held;
        });
    }

    /** A course outcome is the version's own only through the entry it hangs on. */
    private function withinVersion(Curriculum $version, CourseOutcome $outcome): CourseOutcome
    {
        $held = CourseOutcome::lockForUpdate()->findOrFail($outcome->id);
        $owned = CurriculumCourse::whereKey($held->curriculum_course_id)
            ->where('curriculum_id', $version->id)
            ->exists();
        if (! $owned) {
            $this->refuse('outcome', 'That course outcome belongs to another version.');
        }

        return $held;
    }

    private function rewrite(Model $outcome, string $statement, User $actor, PathwayCurriculumAuditAction $action): void
    {
        $from = $outcome->statement;
        $outcome->forceFill(['statement' => $statement])->save();
        $this->audit($actor, $outcome, $action, ['from' => $from, 'to' => $statement]);
    }

    private function drafting(Curriculum $version): Curriculum
    {
        $locked = Curriculum::lockForUpdate()->findOrFail($version->id);
        if ($locked->status !== CurriculumStatus::Draft) {
            $this->refuse('status', 'Only a draft version can be edited. Fork the approved version to revise it.');
        }

        return $locked;
    }

    /** @param array<string, string> $details */
    private function audit(User $actor, Model $outcome, PathwayCurriculumAuditAction $action, array $details): void
    {
        AuditLog::forceCreate([
            'actor_id' => $actor->id,
            'subject_key' => AuditLog::subject($outcome),
            'action' => $action->value,
            'occurred_at' => now(),
            'details' => $details,
        ]);
    }

    private function refuse(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
