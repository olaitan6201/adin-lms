<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AllocationRequest extends DomainModel
{
    protected $table = 'allocation_requests';

    protected $fillable = ['lecturer_id', 'offering_id', 'note'];

    public function lecturer(): BelongsTo
    {
        return $this->belongsTo(Lecturer::class, 'lecturer_id');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class, 'offering_id');
    }
}
