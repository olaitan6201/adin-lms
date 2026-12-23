<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The last source row the feed accepted for one portal record, and the local row it became.
 *
 * One line per view and key rather than per write, because the question a replay asks is about the source:
 * has this row moved since the LMS last took it? `source_revision` and `payload_digest` answer that together —
 * the first is what the publisher says, the second is what arrived — and a replay that finds both unchanged is
 * a no-op the feed can prove. A row a writer places into a second table beside its own record, such as a
 * programme's levels, is named in the run's counts and the audit trail rather than by a line of its own here.
 *
 * `run_id` names the walk that most recently accepted this row, which is not the walk that most recently read it: a
 * load that saw a record and declined it as retired or outranked read it and took nothing. That second marker is
 * what lets the feed tell a record the portal stopped exporting from one it stopped accepting, so the two stay apart.
 *
 * `target_table` and `target_id` are nullable because the feed also reads views whose records it reports
 * instead of writing: a claim about who may mark a paper arrives here with no row behind it by design.
 */
class PortalFeedRecord extends DomainModel
{
    protected $table = 'portal_feed_records';

    protected function casts(): array
    {
        return [
            'key_data' => 'array',
            'source_revision' => 'integer',
        ];
    }

    /** The walk most recently accepted this row. */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PortalFeedRun::class, 'run_id');
    }

    /** The last walk that carried the whole view this row belongs to. */
    public function completeRun(): BelongsTo
    {
        return $this->belongsTo(PortalFeedRun::class, 'complete_run_id');
    }
}
