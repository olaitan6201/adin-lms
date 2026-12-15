<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One matched pair inside an originality report: this version against another version of the same
 * assignment, with the shared wording that justifies the number.
 *
 * The other side is a submission version identifier only. Naming the other learner is the desk's
 * decision, taken against the reader's authority to mark that script, and never a property of this row.
 */
class OriginalityMatch extends DomainModel
{
    protected $table = 'originality_matches';

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'evidence' => 'array',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(OriginalityReport::class, 'report_id');
    }

    public function against(): BelongsTo
    {
        return $this->belongsTo(SubmissionVersion::class, 'against_submission_version_id');
    }
}
