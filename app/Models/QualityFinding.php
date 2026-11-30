<?php

namespace App\Models;

use App\Enums\QualityCheckCode;
use App\Enums\QualityFindingSeverity;
use App\Enums\QualityFindingState;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A finding raised by a failed compliance check. `first_recorded_at` survives re-runs so the
 * desk reports the age of the finding rather than the age of the latest run.
 */
final class QualityFinding extends DomainModel
{
    protected function casts(): array
    {
        return [
            'check_code' => QualityCheckCode::class,
            'severity' => QualityFindingSeverity::class,
            'state' => QualityFindingState::class,
            'first_recorded_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function raisedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by');
    }

    public function lastRun(): BelongsTo
    {
        return $this->belongsTo(QualityRun::class, 'last_run_id');
    }
}
