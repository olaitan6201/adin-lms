<?php

namespace App\Models;

use App\Services\Assessment\PeerReviewSettings;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Assignment extends DomainModel
{
    protected $table = 'assignments';

    protected function casts(): array
    {
        return [
            'opens_at' => 'immutable_datetime',
            'due_at' => 'immutable_datetime',
            'closes_at' => 'immutable_datetime',
            'accepted_formats' => 'array',
            'late_policy' => 'array',
            'peer_review' => 'array',
            'editable' => 'boolean',
            'group_work' => 'boolean',
            'issue_receipt' => 'boolean',
            'return_marked_script' => 'boolean',
            'allow_comment_thread' => 'boolean',
            'show_rubric_before_submission' => 'boolean',
        ];
    }

    /**
     * This assignment's peer review plan, read the one way the platform reads it. An assignment that was never
     * given a plan is off, so no caller has to repeat the null check the setting deserves.
     *
     * @return array<string, mixed>
     */
    public function peerReview(): array
    {
        return PeerReviewSettings::read($this->peer_review);
    }

    /** The penalty that applies to work accepted after the due date, or zero when it is refused. */
    public function latePenaltyPercent(): int
    {
        $policy = $this->late_policy ?? [];

        if (! ($policy['allow'] ?? false)) {
            return 0;
        }

        return max(0, min(100, (int) ($policy['penalty_percent'] ?? 0)));
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(AssessmentItem::class, 'item_id');
    }

    public function references(): HasMany
    {
        return $this->hasMany(AssignmentReference::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(SubmissionReview::class, 'assignment_id');
    }
}
