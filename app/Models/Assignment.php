<?php

namespace App\Models;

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
            'editable' => 'boolean',
            'group_work' => 'boolean',
            'issue_receipt' => 'boolean',
            'return_marked_script' => 'boolean',
            'allow_comment_thread' => 'boolean',
            'show_rubric_before_submission' => 'boolean',
        ];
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
}
