<?php

namespace App\Models;

use App\Enums\PortalFeedOutcome;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One walk of one portal view, kept whether or not it changed a register.
 *
 * `rows_read` counts the rows the walk's committed batches reached and `rows_refused` the part of them the
 * registers could not hold. Neither is a created-or-updated tally: a ledger counter moved by a batch that later
 * rolled back would leave this row describing records the LMS does not hold. Which tables a run wrote, and how
 * far, is the audit trail's per-table entry for the same load. A replay that moved nothing has no audit entry at
 * all, which is exactly why this row exists beside it.
 *
 * `sealed_at` is null while the walk runs, so a process stopped mid-load is visible as a run that never
 * reported an end rather than disappearing with it. `cap` is the operator's own limit, carried because a
 * short count read without it looks like a quiet register.
 */
class PortalFeedRun extends DomainModel
{
    protected $table = 'portal_feed_runs';

    protected function casts(): array
    {
        return [
            'outcome' => PortalFeedOutcome::class,
            'cap' => 'integer',
            'publisher_revision' => 'integer',
            'rows_published' => 'integer',
            'rows_orderable' => 'integer',
            'rows_read' => 'integer',
            'rows_refused' => 'integer',
            'gaps' => 'array',
            'started_at' => 'immutable_datetime',
            'sealed_at' => 'immutable_datetime',
        ];
    }

    /** The officer who started the load, when a person started it rather than a schedule. */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * @return HasMany<PortalFeedRecord>
     */
    public function records(): HasMany
    {
        return $this->hasMany(PortalFeedRecord::class, 'run_id');
    }
}
