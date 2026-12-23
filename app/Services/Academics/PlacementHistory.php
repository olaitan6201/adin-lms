<?php

namespace App\Services\Academics;

use App\Models\OfficialRegistration;
use App\Models\PlacementUpdate;
use Illuminate\Database\Eloquent\Builder;

/**
 * The review history a registration number carries, read either to report it or to claim its next place.
 *
 * A registrar typing a CSV names the place a row takes; a source that only states a learner's standing cannot, so
 * the register numbers that snapshot after the row its own history ends on. Whether the read may be taken without a
 * lock depends on what the caller does with the answer. A report says what a load would queue, and standing between
 * an officer and the register while promising nothing would be a lock a preview never earned. A claim decides the
 * number a write is about to take, and two snapshots handed for one registration read at the same moment would both
 * be told the same place is free — the second then fails as a collision rather than arriving as the next review row.
 *
 * The lock is the registration's own row, which is the lock {@see PlacementIdentity::resolve()} takes before it
 * writes history beneath it. A claim therefore asks for what the write that follows already holds, and arrives
 * behind the learner's row that {@see OfficialPlacementRegister::queueNext()} holds first: student, registration,
 * then history is the order the queueing path takes its locks in, which is what keeps numbering a snapshot from
 * deadlocking against an upload or an approval for the same learner.
 */
final class PlacementHistory
{
    /**
     * The row a registration's history ends on, or nothing while it holds none. A split registration answers
     * nothing either way: an officer settles which record the history belongs to before a row beneath it can be
     * reviewed or numbered.
     *
     * @param  bool  $claims  whether the caller will write the next place from this answer
     */
    public function endsOn(PlacementCsvRow $snapshot, bool $claims): ?PlacementUpdate
    {
        $held = OfficialRegistration::query()
            ->where('registration_code', $snapshot->registrationId)
            ->when($claims, fn (Builder $query) => $query->lockForUpdate())
            ->pluck('id');

        if ($held->count() !== 1) {
            return null;
        }

        return PlacementUpdate::query()
            ->where('official_registration_id', $held->first())
            ->orderByDesc('update_number')
            ->when($claims, fn (Builder $query) => $query->lockForUpdate())
            ->first();
    }
}
