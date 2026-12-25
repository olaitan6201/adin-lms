<?php

namespace App\Models;

use App\Enums\Learning\AttendanceMethod;
use App\Enums\Learning\AttendanceStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends DomainModel
{
    protected $table = 'attendance';

    protected function casts(): array
    {
        return [
            'status' => AttendanceStatus::class,
            'method' => AttendanceMethod::class,

            'recorded_at' => 'immutable_datetime',
        ];
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * Marks held for a person the institution keeps as a learner. The register also carries an allocated
     * lecturer's own presence, and one person can be both: the class key allows a single row each, so a
     * learner measure that counts every row charges the lecturer's attendance to the student body.
     */
    public function scopeLearners(Builder $query): Builder
    {
        return $query->whereIn(
            'attendance.user_id',
            Student::query()->select('user_id')->whereNotNull('user_id'),
        );
    }
}
