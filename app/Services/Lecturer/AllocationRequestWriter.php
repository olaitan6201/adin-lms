<?php

namespace App\Services\Lecturer;

use App\Enums\AllocationRequestAuditAction;
use App\Models\AllocationRequest;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Files a lecturer's request for an additional teaching allocation: the record the academic office
 * reads on the delivery desk, plus the audit entry that keeps who asked for what and when.
 */
final class AllocationRequestWriter
{
    public function file(User $actor, string $offeringId, ?string $note): AllocationRequest
    {
        $lecturer = $actor->lecturer;
        abort_unless($lecturer !== null, 403);

        return DB::transaction(function () use ($actor, $lecturer, $offeringId, $note): AllocationRequest {
            $request = AllocationRequest::forceCreate([
                'lecturer_id' => $lecturer->id,
                'offering_id' => $offeringId,
                'note' => $note,
            ]);

            AuditLog::forceCreate([
                'actor_id' => $actor->id,
                'subject_key' => AuditLog::subject($request),
                'action' => AllocationRequestAuditAction::Requested->value,
                'occurred_at' => now(),
                'details' => [
                    'lecturer' => $lecturer->id,
                    'offering' => $offeringId,
                    'note' => $note,
                ],
            ]);

            return $request;
        }, 3);
    }
}
