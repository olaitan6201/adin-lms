<?php

namespace App\Models;

use App\Enums\BookingState;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends DomainModel
{
    protected $table = 'bookings';

    protected $fillable = [
        'slot_id',
        'student_id',
        'state',
        'purpose',
        'decision_note',
        'decided_by',
        'decided_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'state' => BookingState::class,
            'decided_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(BookingSlot::class, 'slot_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    /** The staff member who accepted or declined, so the register can say who decided. */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function holdsSeat(): bool
    {
        return $this->state->holdsSeat();
    }
}
