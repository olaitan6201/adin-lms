<?php

namespace App\Models;

use App\Enums\Learning\ClassStatus;
use App\Enums\Learning\MeetingProvider;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassSession extends DomainModel
{
    protected $table = 'classes';

    protected function casts(): array
    {
        return [
            'status' => ClassStatus::class,
            'meeting_provider' => MeetingProvider::class,

            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'revision' => 'integer',
        ];
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class, 'offering_id');
    }

    /** The last person to save this session, so a refused stale write can name them. */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function recordingMaterial(): BelongsTo
    {
        return $this->belongsTo(LearningMaterial::class, 'recording_material_id');
    }
}
