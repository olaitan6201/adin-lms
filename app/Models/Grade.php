<?php

namespace App\Models;

use App\Enums\Assessment\ModerationStatus;
use App\Models\Concerns\RevisionLedger;
use Illuminate\Contracts\Database\Query\Builder as QueryContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Grade extends DomainModel
{
    use RevisionLedger;

    protected $table = 'grades';

    protected function casts(): array
    {
        return [
            'moderation_status' => ModerationStatus::class,
            'moderated_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
        ];
    }

    /**
     * The released-result gate, over any query however it names the grades table. Reports join grades under an
     * alias, so the four conditions are stated once here rather than copied per read.
     *
     * @template TQuery of QueryContract
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function releasedOn(QueryContract $query, string $alias): QueryContract
    {
        return $query
            ->whereNotNull("$alias.approved_at")
            ->whereNotNull("$alias.approved_by")
            ->where("$alias.moderation_status", ModerationStatus::Approved)
            ->where("$alias.published_at", '<=', now());
    }

    public function scopePublished(Builder $query): Builder
    {
        return static::releasedOn($query, 'grades');
    }

    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class, 'enrolment_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(GradingPolicy::class, 'policy_id');
    }

    public function moderatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
