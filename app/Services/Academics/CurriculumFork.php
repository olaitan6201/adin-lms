<?php

namespace App\Services\Academics;

use App\Enums\CurriculumStatus;
use App\Enums\PathwayCurriculumAuditAction;
use App\Models\AuditLog;
use App\Models\CourseOutcome;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\OutcomeMapping;
use App\Models\Prerequisite;
use App\Models\Programme;
use App\Models\ProgrammeOutcome;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reopens an approved curriculum version as the next draft.
 *
 * An approved version is the record offerings cite, so its rows are never rewritten: the revision arrives as a
 * new Draft with a copied course list, outcomes and prerequisite edges, and the approved version keeps its
 * actor, time and status. The Programme row is locked while the next version number is chosen, so two editors
 * forking the same plan cannot both claim it. Versions written by the institutional feed are refused here too —
 * their numbering belongs to `portal:hydrate`.
 */
final class CurriculumFork
{
    public function from(Curriculum $version, User $actor): Curriculum
    {
        return DB::transaction(function () use ($version, $actor): Curriculum {
            $source = $this->approved($version);
            Programme::lockForUpdate()->findOrFail($source->programme_id);
            $draft = Curriculum::forceCreate([
                'programme_id' => $source->programme_id,
                'version' => Curriculum::where('programme_id', $source->programme_id)->max('version') + 1,
                'framework_revision' => $source->framework_revision,
                'status' => CurriculumStatus::Draft,
            ]);
            $entries = $this->copyEntries($source, $draft);
            $this->copyOutcomes($source, $draft, $entries);
            AuditLog::forceCreate([
                'actor_id' => $actor->id,
                'subject_key' => AuditLog::subject($draft),
                'action' => PathwayCurriculumAuditAction::Forked->value,
                'occurred_at' => now(),
                'details' => ['from' => $source->id, 'version' => $draft->version],
            ]);

            return $draft;
        });
    }

    /** @return array<string, string> old entry id => copied entry id */
    private function copyEntries(Curriculum $source, Curriculum $draft): array
    {
        $entries = [];
        foreach (CurriculumCourse::where('curriculum_id', $source->id)->get() as $entry) {
            $copy = $entry->replicate()->forceFill(['curriculum_id' => $draft->id]);
            $copy->save();
            $entries[$entry->id] = $copy->id;
        }

        foreach (Prerequisite::whereIn('curriculum_course_id', array_keys($entries))->get() as $edge) {
            // required_course_id names a catalogue course, so it carries across versions unchanged.
            $edge->replicate()->forceFill(['curriculum_course_id' => $entries[$edge->curriculum_course_id]])->save();
        }

        return $entries;
    }

    /** @param array<string, string> $entries */
    private function copyOutcomes(Curriculum $source, Curriculum $draft, array $entries): void
    {
        $programme = [];
        foreach (ProgrammeOutcome::where('curriculum_id', $source->id)->get() as $outcome) {
            $copy = $outcome->replicate()->forceFill(['curriculum_id' => $draft->id]);
            $copy->save();
            $programme[$outcome->id] = $copy->id;
        }

        $course = [];
        foreach (CourseOutcome::whereIn('curriculum_course_id', array_keys($entries))->get() as $outcome) {
            $copy = $outcome->replicate()->forceFill(['curriculum_course_id' => $entries[$outcome->curriculum_course_id]]);
            $copy->save();
            $course[$outcome->id] = $copy->id;
        }

        foreach (OutcomeMapping::whereIn('course_outcome_id', array_keys($course))->get() as $mapping) {
            $mapping->replicate()->forceFill([
                'course_outcome_id' => $course[$mapping->course_outcome_id],
                'programme_outcome_id' => $programme[$mapping->programme_outcome_id],
            ])->save();
        }
    }

    private function approved(Curriculum $version): Curriculum
    {
        $locked = Curriculum::lockForUpdate()->findOrFail($version->id);
        if ($locked->academic_pathway_id !== null) {
            $this->refuse('This version is written by the institutional feed, so it is read only here.');
        }

        if ($locked->status !== CurriculumStatus::Approved) {
            $this->refuse('Only an approved version can be forked into a new draft.');
        }

        return $locked;
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['status' => $message]);
    }
}
