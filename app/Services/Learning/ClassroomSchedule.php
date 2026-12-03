<?php

namespace App\Services\Learning;

use App\Enums\Learning\ClassAnnouncementAudience;
use App\Enums\Learning\ClassroomAuditAction;
use App\Enums\Learning\ClassStatus;
use App\Http\Requests\Admin\ScheduleClassRequest;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\LearningMaterial;
use App\Models\Offering;
use App\Models\User;
use App\Policies\ClassroomRecordingPolicy;
use App\Services\Learning\Conferencing\ClassroomMeeting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ClassroomSchedule
{
    public function __construct(
        private ClassSessionWriter $writer,
        private ClassroomNotices $notices,
        private ClassroomRecordingPolicy $recordings,
        private ClassroomMeeting $meeting,
    ) {}

    public function save(ScheduleClassRequest $request, ?ClassSession $session = null): ClassSession
    {
        abort_unless($request->user()->can('manage-delivery-links'), 403);
        $audience = ClassAnnouncementAudience::from($request->validated('announcement', 'none'));
        $meeting = $this->meeting->resolve($request, $session);

        return DB::transaction(function () use ($request, $session, $audience, $meeting): ClassSession {
            $current = $session === null ? null : ClassSession::lockForUpdate()->findOrFail($session->id);
            $offering = Offering::whereExternalOfferingId($request->offeringId())->firstOrFail();
            if ($current !== null && $current->offering_id !== $offering->id) {
                throw ValidationException::withMessages(['offering' => 'A class must remain in its original offering.']);
            }
            $this->notices->validateAudience($offering->id, $audience);

            $data = $request->payload($meeting, $current);
            if (array_key_exists('recordingMaterialId', $request->validated())
                && $data['recording_material_id'] !== $current?->recording_material_id) {
                $this->validateRecording($request->user(), $offering, $data['recording_material_id']);
            }

            $created = $current === null;
            $saved = $this->writer->save($offering, $data, $current);
            $changed = $created || $saved->wasChanged(array_keys($data));
            $selectedAudience = array_key_exists('announcement', $request->validated()) ? $audience : null;
            if ($changed || $selectedAudience !== null) {
                $this->audit($request->user(), $saved, $created, $changed, $selectedAudience);
            }
            $this->notices->record($saved, $audience);

            return $saved;
        }, 3);
    }

    private function validateRecording(User $actor, Offering $offering, ?string $id): void
    {
        abort_unless($this->recordings->update($actor, $offering), 403);
        if ($id === null) {
            return;
        }

        $material = LearningMaterial::whereKey($id)
            ->whereHas('module', fn ($query) => $query->where('offering_id', $offering->id))
            ->lockForUpdate()->first();
        if ($material === null) {
            throw ValidationException::withMessages(['recordingMaterialId' => 'Choose a resource from this offering.']);
        }
    }

    private function audit(User $actor, ClassSession $session, bool $created, bool $changed, ?ClassAnnouncementAudience $audience): void
    {
        $action = match (true) {
            ! $changed => ClassroomAuditAction::AudienceSelected,
            $session->status === ClassStatus::Cancelled => ClassroomAuditAction::Cancelled,
            $created => ClassroomAuditAction::Scheduled,
            default => ClassroomAuditAction::Updated,
        };
        AuditLog::forceCreate([
            'actor_id' => $actor->id,
            'subject_key' => AuditLog::subject($session),
            'action' => $action->value,
            'occurred_at' => now(),
            'details' => [
                'offering' => $session->offering_id,
                'starts_at' => $session->starts_at->toIso8601String(),
                'ends_at' => $session->ends_at->toIso8601String(),
                'status' => $session->status->value,
                'provider' => $session->meeting_provider?->value,
                ...($audience === null ? [] : ['announcement' => $audience->value]),
            ],
        ]);
    }
}
