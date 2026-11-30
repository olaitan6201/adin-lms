<?php

namespace App\Services\Academics;

use App\Enums\OfferingAuditAction;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Roster\ImportRosterFile;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Delivery-desk entry point to the registrar roster feed. The reconciliation itself stays in
 * ImportRosterFile: rows are keyed by the upstream student and offering identifiers, an older
 * revision is ignored so a replay is safe, and a withdrawn row revokes access without touching
 * academic history. Only the desk receipt and the audit line are added here.
 */
final class DeliveryRosterImport
{
    public function __construct(private ImportRosterFile $roster) {}

    public function run(UploadedFile $file, User $actor): int
    {
        try {
            return DB::transaction(function () use ($file, $actor): int {
                $count = $this->roster->import($file->getPathname());
                AuditLog::forceCreate([
                    'actor_id' => $actor->id,
                    'subject_key' => 'feed:registrations',
                    'action' => OfferingAuditAction::RosterFeedReconciled->value,
                    'occurred_at' => now(),
                    'details' => ['count' => $count, 'entry' => 'admin.delivery'],
                ]);

                return $count;
            }, 3);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['feed' => $error->getMessage()]);
        }
    }
}
