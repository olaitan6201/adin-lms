<?php

namespace App\Models;

use App\Enums\Learning\LessonActivityType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Module extends DomainModel
{
    use HasFactory;

    protected $table = 'modules';

    protected function casts(): array
    {
        return [
            'opens_at' => 'immutable_datetime',
            'closes_at' => 'immutable_datetime',
            'activity_type' => LessonActivityType::class,
            'duration_minutes' => 'integer',
            'revision' => 'integer',
        ];
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class, 'offering_id');
    }

    /** The last person to save this lesson, so a refused stale write can name them. */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
