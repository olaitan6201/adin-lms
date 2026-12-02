<?php

namespace App\Services\Academics;

use App\Enums\OfferingAuditAction;
use App\Models\AuditLog;
use App\Models\Offering;
use App\Models\User;
use App\Services\Roster\ImportRosterFile;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Delivery-desk entry point to the registrar roster feed. The reconciliation itself stays in
 * ImportRosterFile: rows are keyed by the upstream student identifier and the offering the operator
 * chose from the desk lookup, so nobody types a reference. An older revision is ignored so a replay
 * is safe, and a withdrawn row revokes access without touching academic history. Only the desk
 * receipt and the audit line are added here.
 */
final class DeliveryRosterImport
{
    public function __construct(private ImportRosterFile $roster) {}

    public function run(UploadedFile $file, Offering $offering, User $actor): int
    {
        try {
            return DB::transaction(function () use ($file, $offering, $actor): int {
                $count = $this->roster->import($file->getPathname(), (string) $offering->external_offering_id);
                AuditLog::forceCreate([
                    'actor_id' => $actor->id,
                    'subject_key' => 'feed:registrations',
                    'action' => OfferingAuditAction::RosterFeedReconciled->value,
                    'occurred_at' => now(),
                    'details' => ['count' => $count, 'entry' => 'admin.delivery', 'offering' => $offering->external_offering_id],
                ]);

                return $count;
            }, 3);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['feed' => $error->getMessage()]);
        }
    }
}
