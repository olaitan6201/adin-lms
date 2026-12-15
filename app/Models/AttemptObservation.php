<?php

namespace App\Models;

use App\Enums\Assessment\ObservationTrigger;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One webcam frame the examination hall kept for a running attempt.
 *
 * The row is only an index: the JPEG itself sits on the private academic disk under `object_key`, and
 * `checksum` is the SHA-256 the platform computed while writing it, so a reader can tell the stored frame
 * from anything else that key came to hold. `expires_at` is the retention promise made to the candidate,
 * carried on every row rather than derived, so changing the config later cannot lengthen an existing
 * sitting's retention.
 */
class AttemptObservation extends DomainModel
{
    protected $table = 'attempt_observations';

    protected function casts(): array
    {
        return [
            'trigger' => ObservationTrigger::class,
            'captured_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'bytes' => 'integer',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ExaminationAttempt::class, 'examination_attempt_id');
    }
}
