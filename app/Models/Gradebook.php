<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Gradebook extends DomainModel
{
    protected $table = 'gradebooks';

    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class, 'offering_id');
    }

    public function components(): HasMany
    {
        return $this->hasMany(AssessmentComponent::class, 'gradebook_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(GradingPolicy::class, 'policy_id');
    }
}
