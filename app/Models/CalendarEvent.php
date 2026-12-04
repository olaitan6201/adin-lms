<?php

namespace App\Models;

use App\Enums\CalendarEventKind;
use Database\Factories\CalendarEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An institutional date recorded on the calendar desk.
 *
 * Teaching sessions, assessment deadlines and examinations keep their own domain
 * records; this model holds the dates that belong to no other register.
 */
class CalendarEvent extends DomainModel
{
    /** @use HasFactory<CalendarEventFactory> */
    use HasFactory;

    protected $fillable = ['title', 'kind', 'starts_at', 'reference', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'kind' => CalendarEventKind::class,
            'starts_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
