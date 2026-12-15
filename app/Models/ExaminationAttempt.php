<?php

namespace App\Models;

use App\Enums\Assessment\AttemptState;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExaminationAttempt extends DomainModel
{
    protected $table = 'examination_attempts';

    /**
     * The hall's own record of one candidate.
     *
     * Receipts, the breach tally and the flag are invigilation state: a candidate reads the *consequence* of
     * a breach — a closed paper — through `state` and `submitted_at`, never a running count they could
     * bargain with or reset by reloading. Serialization is where that boundary holds, so every record of the
     * tally stays out of the attributes a page can reach.
     */
    protected $hidden = ['visibility_receipts', 'violation_count', 'flagged_at', 'acknowledged_at'];

    protected function casts(): array
    {
        return [
            'visibility_receipts' => 'array',
            'state' => AttemptState::class,
            'violation_count' => 'integer',
            'started_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'acknowledged_at' => 'immutable_datetime',
            'flagged_at' => 'immutable_datetime',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Examination::class, 'exam_id');
    }

    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class, 'enrolment_id');
    }

    /** The webcam frames the hall kept while this candidate sat, newest first only at the desks that ask. */
    public function observations(): HasMany
    {
        return $this->hasMany(AttemptObservation::class, 'examination_attempt_id');
    }
}
