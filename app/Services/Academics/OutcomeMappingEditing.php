<?php

namespace App\Services\Academics;

use App\Enums\CurriculumStatus;
use App\Enums\PathwayCurriculumAuditAction;
use App\Models\AuditLog;
use App\Models\CourseOutcome;
use App\Models\Curriculum;
use App\Models\OutcomeMapping;
use App\Models\ProgrammeOutcome;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records which programme outcome a course outcome serves, inside one curriculum version.
 *
 * Mapping is the quality lead's act rather than the curriculum editor's: it says nothing about which courses the
 * plan carries, only whether each of them aims at something the programme promises. So these writes open a
 * version the institutional feed wrote as readily as one the institution authored, and stop at an Approved
 * version, whose rows offerings cite and which is revised by forking. Both ends have to name outcomes of the same
 * version — a link that crosses versions would report coverage the learner never had a chance to earn.
 */
final class OutcomeMappingEditing
{
    /**
     * Maps a course outcome onto a programme outcome, once.
     *
     * @param  array<string, string>  $data
     */
    public function link(Curriculum $version, array $data, User $actor): ?OutcomeMapping
    {
        return DB::transaction(function () use ($version, $data, $actor): ?OutcomeMapping {
            $open = $this->open($version);
            [$learned, $target] = $this->sameVersion($open, $data['course_outcome_id'], $data['programme_outcome_id']);
            if ($this->existing($learned, $target) !== null) {
                return null;
            }

            $mapping = OutcomeMapping::forceCreate([
                'course_outcome_id' => $learned->id,
                'programme_outcome_id' => $target->id,
            ]);
            $this->audit($actor, $mapping, PathwayCurriculumAuditAction::OutcomeMapped, $this->pair($mapping));

            return $mapping;
        });
    }

    /**
     * Moves an existing link to another pair of outcomes in the same version.
     *
     * @param  array<string, string>  $data
     */
    public function repoint(Curriculum $version, OutcomeMapping $mapping, array $data, User $actor): OutcomeMapping
    {
        return DB::transaction(function () use ($version, $mapping, $data, $actor): OutcomeMapping {
            $open = $this->open($version);
            $held = OutcomeMapping::lockForUpdate()->findOrFail($mapping->id);
            $from = $this->pair($held);
            $this->sameVersion($open, $held->course_outcome_id, $held->programme_outcome_id);
            [$learned, $target] = $this->sameVersion($open, $data['course_outcome_id'], $data['programme_outcome_id']);
            $clash = $this->existing($learned, $target);
            if ($clash !== null && $clash->id !== $held->id) {
                $this->refuse('programme_outcome_id', 'That pair of outcomes is already mapped.');
            }

            $held->forceFill([
                'course_outcome_id' => $learned->id,
                'programme_outcome_id' => $target->id,
            ])->save();
            $this->audit($actor, $held, PathwayCurriculumAuditAction::OutcomeMapped, [
                'from' => $from,
                'to' => $this->pair($held),
            ]);

            return $held;
        });
    }

    /** Withdraws a link, leaving both outcome rows where they are. */
    public function unlink(Curriculum $version, OutcomeMapping $mapping, User $actor): void
    {
        DB::transaction(function () use ($version, $mapping, $actor): void {
            $open = $this->open($version);
            $held = OutcomeMapping::lockForUpdate()->findOrFail($mapping->id);
            $pair = $this->pair($held);
            $this->sameVersion($open, $held->course_outcome_id, $held->programme_outcome_id);
            $held->delete();
            $this->audit($actor, $held, PathwayCurriculumAuditAction::OutcomeRemoved, $pair);
        });
    }

    private function open(Curriculum $version): Curriculum
    {
        $locked = Curriculum::lockForUpdate()->findOrFail($version->id);
        if ($locked->status === CurriculumStatus::Approved) {
            $this->refuse('status', 'Only a draft or reviewed version can be remapped. Fork the approved version to revise it.');
        }

        return $locked;
    }

    /** @return array{course_outcome: string, programme_outcome: string} */
    private function pair(OutcomeMapping $mapping): array
    {
        return [
            'course_outcome' => $mapping->course_outcome_id,
            'programme_outcome' => $mapping->programme_outcome_id,
        ];
    }

    /** @return array{CourseOutcome, ProgrammeOutcome} Both ends of the link, read as this version's own. */
    private function sameVersion(Curriculum $version, string $learned, string $target): array
    {
        $course = CourseOutcome::whereKey($learned)
            ->whereHas('curriculumCourse', fn (Builder $rows): Builder => $rows->where('curriculum_id', $version->id))
            ->first();
        $programme = ProgrammeOutcome::whereKey($target)->where('curriculum_id', $version->id)->first();
        if ($course === null || $programme === null) {
            $this->refuse('mapping', 'Both outcomes must belong to this version.');
        }

        return [$course, $programme];
    }

    private function existing(CourseOutcome $learned, ProgrammeOutcome $target): ?OutcomeMapping
    {
        return OutcomeMapping::where('course_outcome_id', $learned->id)
            ->where('programme_outcome_id', $target->id)
            ->lockForUpdate()
            ->first();
    }

    /** @param array<string, mixed> $details */
    private function audit(User $actor, OutcomeMapping $mapping, PathwayCurriculumAuditAction $action, array $details): void
    {
        AuditLog::forceCreate([
            'actor_id' => $actor->id,
            'subject_key' => AuditLog::subject($mapping),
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
