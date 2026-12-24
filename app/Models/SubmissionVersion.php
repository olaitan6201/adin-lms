<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class SubmissionVersion extends DomainModel
{
    protected $table = 'submission_versions';

    protected function casts(): array
    {
        return [
            'submitted_at' => 'immutable_datetime',
        ];
    }

    /**
     * One script per submission for an assignment: the newest revision, ranked by the database so which row wins
     * never depends on the order the ledger came back in. Ordered by submission, so a reader that walks the scripts
     * in this order sees the same sequence every time.
     */
    public function scopeNewestPerSubmission(Builder $query, string $assignmentId): Builder
    {
        $ranked = DB::table('submission_versions as v')
            ->join('submissions as s', 's.id', '=', 'v.submission_id')
            ->where('s.assignment_id', $assignmentId)
            ->select('v.id')
            ->selectRaw('row_number() over (partition by v.submission_id order by v.revision desc, v.id desc) as newest');

        return $query
            ->whereIn('id', fn (QueryBuilder $hand): mixed => $hand->fromSub($ranked, 'hand')
                ->select('hand.id')
                ->where('hand.newest', 1))
            ->orderBy('submission_id');
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class, 'submission_id');
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
