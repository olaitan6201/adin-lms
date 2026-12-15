<?php

namespace App\Models;

use App\Enums\BookingState;
use App\Enums\Learning\MeetingProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookingSlot extends DomainModel
{
    protected $table = 'booking_slots';

    /** The booking states that occupy a seat: an answer still awaited and an accepted meeting. */
    public const SEATED = [BookingState::Requested->value, BookingState::Confirmed->value];

    protected $fillable = [
        'lecturer_id',
        'offering_id',
        'topic',
        'brief',
        'starts_at',
        'ends_at',
        'duration_minutes',
        'capacity',
        'meeting_provider',
        'meeting_room',
        'meeting_url',
        'withdrawn_at',
    ];

    protected function casts(): array
    {
        return [
            'meeting_provider' => MeetingProvider::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
            'duration_minutes' => 'integer',
            'capacity' => 'integer',
        ];
    }

    public function lecturer(): BelongsTo
    {
        return $this->belongsTo(Lecturer::class, 'lecturer_id');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class, 'offering_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'slot_id');
    }

    /**
     * Only live requests hold a seat. A cancelled or declined meeting gives its place back, which is
     * what lets the count below be compared against capacity without re-reading the dead rows.
     */
    public function seats(): HasMany
    {
        return $this->hasMany(Booking::class, 'slot_id')->whereIn('state', self::SEATED);
    }

    /**
     * Times a learner may still ask for: not taken down, not begun, scoped to a course they are
     * registered on, belonging to a lecturer they are entitled to reach, and with a seat the live
     * requests have not filled. The seat count is correlated so the board never lists a full time.
     *
     * @param  list<string>  $lecturerIds
     * @param  list<string>  $offeringIds
     */
    public function scopeOffered(Builder $query, array $lecturerIds, array $offeringIds): Builder
    {
        $held = Booking::query()
            ->selectRaw('count(*)')
            ->whereColumn('bookings.slot_id', 'booking_slots.id')
            ->whereIn('bookings.state', self::SEATED);

        return $query
            ->whereIn('lecturer_id', $lecturerIds)
            ->where(fn (Builder $scope): Builder => $scope->whereNull('offering_id')->orWhereIn('offering_id', $offeringIds))
            ->whereNull('withdrawn_at')
            ->where('starts_at', '>', now())
            ->whereRaw('('.$held->toSql().') < booking_slots.capacity', $held->getBindings());
    }

    /** A withdrawn or already-started slot is no longer offered, however many seats it has left. */
    public function acceptsRequests(): bool
    {
        return $this->withdrawn_at === null && $this->starts_at->isFuture();
    }
}
