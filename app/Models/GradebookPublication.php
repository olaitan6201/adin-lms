<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One immutable version of a released gradebook sheet. The released Grade rows keep published_at
 * as the visibility flag every learner surface reads; this record versions who released which
 * result revisions, when, and with what reason.
 */
class GradebookPublication extends DomainModel
{
    protected $table = 'gradebook_publications';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'released_at' => 'immutable_datetime',
            'snapshot' => 'array',
        ];
    }

    public function gradebook(): BelongsTo
    {
        return $this->belongsTo(Gradebook::class, 'gradebook_id');
    }

    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }
}
