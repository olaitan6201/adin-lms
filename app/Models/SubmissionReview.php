<?php

namespace App\Models;

use App\Enums\Assessment\PeerReviewState;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubmissionReview extends DomainModel
{
    protected $table = 'submission_reviews';

    protected function casts(): array
    {
        return [
            'state' => PeerReviewState::class,
            'rubric_selections' => 'array',
            'assigned_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'declined_at' => 'immutable_datetime',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class, 'assignment_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(SubmissionVersion::class, 'submission_version_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class, 'reviewer_enrolment_id');
    }

    /** The whole study group a team booking was paired to, for an assignment set as group work. */
    public function reviewerGroup(): BelongsTo
    {
        return $this->belongsTo(StudyGroup::class, 'reviewer_group_id');
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function declinedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'declined_by');
    }

    /**
     * The pseudonym the author is shown in place of a person. The number is the stored fact; the words belong
     * here so the copy appears at the response boundary and nowhere in the column.
     */
    public function aliasLabel(): string
    {
        return 'Reviewer '.$this->alias;
    }

    /**
     * The state a reader is told. A booking past the closing instant has no future in it even before a sweep
     * writes the row, so the desk never offers "Assigned" for work that can no longer be accepted.
     */
    public function shownState(bool $windowClosed): PeerReviewState
    {
        if ($this->state === PeerReviewState::Assigned && $windowClosed) {
            return PeerReviewState::Expired;
        }

        return $this->state;
    }
}
