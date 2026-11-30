<?php

namespace App\Models;

use App\Enums\QualityRunState;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One versioned execution of the compliance checks, held as history. */
final class QualityRun extends DomainModel
{
    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'state' => QualityRunState::class,
            'completed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return HasMany<QualityCheckResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(QualityCheckResult::class, 'run_id');
    }

    /** The newest run that finished writing its evidence. */
    public static function latestCompleted(): ?self
    {
        return self::query()->where('state', QualityRunState::Completed)->latest('sequence')->first();
    }
}
