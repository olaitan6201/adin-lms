<?php

namespace App\Services\Learning;

use App\Enums\Learning\ClassroomAuditAction;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\LearningMaterial;
use App\Models\User;
use App\Policies\ClassroomRecordingPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Links an existing resource in the session's own offering to a class as its recording.
 */
final class ClassroomRecordingAttacher
{
    public function __construct(private ClassroomRecordingPolicy $policy) {}

    public function attach(User $actor, ClassSession $session, string $materialId): ClassSession
    {
        abort_unless($this->policy->update($actor, $session->offering()->firstOrFail()), 403);

        return DB::transaction(function () use ($actor, $session, $materialId): ClassSession {
            $current = ClassSession::lockForUpdate()->findOrFail($session->id);
            $material = LearningMaterial::query()
                ->whereKey($materialId)
                ->whereHas('module', fn ($query) => $query->where('offering_id', $current->offering_id))
                ->first();
            if ($material === null) {
                throw ValidationException::withMessages([
                    'recordingMaterialId' => 'Choose a resource from this offering.',
                ]);
            }

            $current->forceFill(['recording_material_id' => $material->id])->save();
            AuditLog::forceCreate([
                'actor_id' => $actor->id,
                'subject_key' => AuditLog::subject($current),
                'action' => ClassroomAuditAction::RecordingAttached->value,
                'occurred_at' => now(),
                'details' => [
                    'offering' => $current->offering_id,
                    'material_id' => $material->id,
                ],
            ]);

            return $current;
        }, 3);
    }
}
