<?php

namespace App\Models;

use App\Models\Concerns\RevisionLedger;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentScore extends DomainModel
{
    use RevisionLedger;

    protected $table = 'assessment_scores';

    protected function casts(): array
    {
        return [
            'changed_at' => 'immutable_datetime',
            'released_at' => 'immutable_datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(AssessmentItem::class, 'item_id');
    }

    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class, 'enrolment_id');
    }

    public function submissionVersion(): BelongsTo
    {
        return $this->belongsTo(SubmissionVersion::class, 'submission_version_id');
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ExaminationAttempt::class, 'attempt_id');
    }

    public function markedFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'marked_file_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
