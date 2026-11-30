<?php

namespace App\Models;

use App\Enums\QualityCheckCode;
use App\Enums\QualityCheckState;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The persisted evidence for one check against one subject. The rule text is stored with the
 * row so a past run keeps reporting the rule it actually applied.
 */
final class QualityCheckResult extends DomainModel
{
    protected function casts(): array
    {
        return [
            'check_code' => QualityCheckCode::class,
            'state' => QualityCheckState::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(QualityRun::class, 'run_id');
    }
}
