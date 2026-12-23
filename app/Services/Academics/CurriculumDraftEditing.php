<?php

namespace App\Services\Academics;

use App\Enums\CurriculumStatus;
use App\Enums\PathwayCurriculumAuditAction;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes the course list of a curriculum version the institution authored itself.
 *
 * Every write opens with the same two refusals, because both are properties of the record rather than of the
 * actor: a version carrying `academic_pathway_id` is the institutional feed's own plan, which
 * `portal:hydrate` rewrites on every pass, and a version that has left Draft has been reviewed or approved and
 * is already cited by offerings, so it is revised by forking a new draft rather than by writing here.
 */
final class CurriculumDraftEditing
{
    /** @var list<string> The columns the entry editor owns; `code` names the course and is handled separately. */
    private const FIELDS = ['title', 'description', 'outline', 'credits', 'level_id', 'semester_position', 'compulsory'];

    public function __construct(private CurriculumPrerequisites $prerequisites) {}

    /**
     * Assigns a catalogue course to the version and records the editor's field set for it.
     *
     * @param  array<string, mixed>  $data
     */
    public function assign(Curriculum $version, array $data, User $actor): CurriculumCourse
    {
        return DB::transaction(function () use ($version, $data, $actor): CurriculumCourse {
            $draft = $this->authorable($version);
            $course = $this->catalogueCourse($draft, $data['code']);
            $entry = CurriculumCourse::forceCreate($this->values($data) + [
                'curriculum_id' => $draft->id,
                'course_id' => $course->id,
            ]);
            $this->audit($actor, $entry, PathwayCurriculumAuditAction::Assigned, [
                'code' => $course->code,
                'fields' => $this->written($data),
            ]);

            return $entry;
        });
    }

    /**
     * Re-reads the editor's field set for a course the version already carries.
     *
     * @param  array<string, mixed>  $data
     */
    public function revise(Curriculum $version, CurriculumCourse $entry, array $data, User $actor): CurriculumCourse
    {
        return DB::transaction(function () use ($version, $entry, $data, $actor): CurriculumCourse {
            $locked = $this->belonging($this->authorable($version), $entry);
            $locked->forceFill($this->values($data))->save();
            $this->audit($actor, $locked, PathwayCurriculumAuditAction::AssignmentUpdated, ['fields' => $this->written($data)]);

            return $locked;
        });
    }

    /** Makes one assigned course of the version require another, refusing a chain that returns to it. */
    public function require(Curriculum $version, CurriculumCourse $entry, string $required, User $actor): bool
    {
        return DB::transaction(function () use ($version, $entry, $required, $actor): bool {
            $locked = $this->belonging($this->authorable($version), $entry);
            $need = $this->sameVersion($locked, $required);
            if (! $this->prerequisites->add($locked, $need->id)) {
                return false;
            }

            $this->audit($actor, $locked, PathwayCurriculumAuditAction::PrerequisiteAdded, ['required' => $need->course->code]);

            return true;
        });
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function values(array $data): array
    {
        return array_intersect_key($data, array_flip(self::FIELDS));
    }

    /** @param array<string, mixed> $data @return list<string> Written columns in editor order, so the trail is stable. */
    private function written(array $data): array
    {
        return array_values(array_intersect(self::FIELDS, array_keys($data)));
    }

    /** @param array<string, string> $details */
    private function audit(User $actor, CurriculumCourse $entry, PathwayCurriculumAuditAction $action, array $details): void
    {
        AuditLog::forceCreate([
            'actor_id' => $actor->id,
            'subject_key' => AuditLog::subject($entry),
            'action' => $action->value,
            'occurred_at' => now(),
            'details' => $details,
        ]);
    }

    private function authorable(Curriculum $version): Curriculum
    {
        $locked = Curriculum::lockForUpdate()->findOrFail($version->id);
        if ($locked->academic_pathway_id !== null) {
            $this->refuse('This version is written by the institutional feed, so it is read only here.');
        }

        if ($locked->status !== CurriculumStatus::Draft) {
            $this->refuse('Only a draft version can be edited. Fork the approved version to revise it.');
        }

        return $locked;
    }

    /** The entry has to be one of this version's courses, whichever route bound it. */
    private function belonging(Curriculum $version, CurriculumCourse $entry): CurriculumCourse
    {
        if ($entry->curriculum_id !== $version->id) {
            throw ValidationException::withMessages(['entry' => 'This course belongs to another curriculum version.']);
        }

        return $entry;
    }

    private function sameVersion(CurriculumCourse $entry, string $required): CurriculumCourse
    {
        $need = CurriculumCourse::where('curriculum_id', $entry->curriculum_id)->with('course')->find($required);
        if ($need === null) {
            throw ValidationException::withMessages(['required_entry_id' => 'Choose a course assigned to this version.']);
        }

        return $need;
    }

    private function catalogueCourse(Curriculum $version, string $code): Course
    {
        $course = Course::unguarded(fn (): Course => Course::firstOrCreate(
            ['code' => $code],
            ['department_id' => $version->programme->department_id],
        ));
        if (CurriculumCourse::where('curriculum_id', $version->id)->where('course_id', $course->id)->exists()) {
            throw ValidationException::withMessages(['code' => "{$course->code} is already assigned to this version."]);
        }

        return $course;
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['status' => $message]);
    }
}
