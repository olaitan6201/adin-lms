<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Examination extends DomainModel
{
    protected $table = 'examinations';

    protected function casts(): array
    {
        return [
            'opens_at' => 'immutable_datetime',
            'closes_at' => 'immutable_datetime',
            'shuffle_options' => 'boolean',
            'shuffle_questions' => 'boolean',
            'security_policy' => 'array',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(AssessmentItem::class, 'item_id');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(ExamSlot::class, 'exam_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ExaminationAttempt::class, 'exam_id');
    }

    public function accommodations(): HasMany
    {
        return $this->hasMany(Accommodation::class, 'exam_id');
    }
}
