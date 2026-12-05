<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GradeScaleVersion extends DomainModel
{
    protected $table = 'grade_scale_versions';

    protected function casts(): array
    {
        return ['boundaries' => 'array'];
    }

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(EntryCohort::class, 'entry_cohort_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }
}
