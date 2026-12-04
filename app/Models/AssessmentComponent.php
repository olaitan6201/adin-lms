<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A weighted slice of a lecturer-configured gradebook. The weight is held once here; the member
 * items carry shares of it so the existing per-item percentage calculation is unchanged.
 */
class AssessmentComponent extends DomainModel
{
    protected $table = 'assessment_components';

    public function gradebook(): BelongsTo
    {
        return $this->belongsTo(Gradebook::class, 'gradebook_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(AssessmentItem::class, 'component_id');
    }
}
