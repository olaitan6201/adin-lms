<?php

namespace App\Services\Academics;

use App\Enums\CourseCatalogueEvent;
use App\Enums\CurriculumDecision;
use App\Enums\CurriculumStatus;
use App\Enums\PathwayCurriculumAuditAction;
use App\Models\AuditLog;
use App\Models\CourseRevision;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CurriculumApproval
{
    public function change(Curriculum|CourseRevision $record, CurriculumDecision $decision, CurriculumStatus $expected, User $actor): void
    {
        Gate::forUser($actor)->authorize($decision->gate());
        DB::transaction(function () use ($record, $decision, $expected, $actor): void {
            $locked = $record->newQuery()->lockForUpdate()->findOrFail($record->id);
            if ($expected !== $decision->sourceStatus()) {
                $this->refuse('This action is unavailable for the submitted state.');
            }
            if ($locked->status === $decision->to()) {
                if ($decision === CurriculumDecision::Approve && ($locked->approved_by === null || $locked->approved_at === null)) {
                    $this->refuse('This record has no complete approval evidence.');
                }
                $this->ready($locked);

                return;
            }
            if ($locked->status !== $expected) {
                $this->refuse('This record has changed. Reload it before making a decision.');
            }
            $this->ready($locked);
            $locked->status = $decision->to();
            if ($decision === CurriculumDecision::Approve) {
                $locked->approved_by = $actor->id;
                $locked->approved_at = now();
            }
            $locked->save();
            $action = $locked instanceof Curriculum
                ? ($decision === CurriculumDecision::Review ? PathwayCurriculumAuditAction::Reviewed : PathwayCurriculumAuditAction::Approved)
                : ($decision === CurriculumDecision::Review ? CourseCatalogueEvent::RevisionReviewed : CourseCatalogueEvent::RevisionApproved);
            AuditLog::forceCreate([
                'actor_id' => $actor->id,
                'subject_key' => AuditLog::subject($locked),
                'action' => $action->value,
                'occurred_at' => now(),
                'details' => ['from' => $expected->value, 'to' => $locked->status->value],
            ]);
        }, 3);
    }

    private function ready(Curriculum|CourseRevision $record): void
    {
        if ($record instanceof CourseRevision) {
            if (blank($record->title) || blank($record->description)) {
                $this->refuse('Record a course title and description before review or approval.');
            }

            return;
        }
        $entries = CurriculumCourse::where('curriculum_id', $record->id)->orderBy('id')->lockForUpdate()->get();
        if ($entries->isEmpty()) {
            $this->refuse('Assign courses before reviewing or approving this version.');
        }
        if ($record->academic_pathway_id === null) {
            return;
        }
        $revisions = CourseRevision::whereIn('id', $entries->pluck('course_revision_id'))
            ->orderBy('id')->sharedLock()->get()->keyBy('id');
        foreach ($entries as $entry) {
            $revision = $revisions->get($entry->course_revision_id);
            if ($revision === null || $revision->status !== CurriculumStatus::Approved
                || $revision->approved_by === null || $revision->approved_at === null) {
                $this->refuse('Approve every exact assigned course revision before reviewing or approving this version.');
            }
        }
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['status' => $message]);
    }
}
