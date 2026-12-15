<?php

namespace App\Enums;

/**
 * The trail entries a booking desk leaves. Each value names the write that produced it so an audit
 * reader can tell a slot being taken down from a meeting being marked as a no-show.
 */
enum BookingAuditAction: string
{
    case SlotPublished = 'booking.slot_published';
    case SlotWithdrawn = 'booking.slot_withdrawn';
    case Requested = 'booking.requested';
    case Confirmed = 'booking.confirmed';
    case Declined = 'booking.declined';
    case Cancelled = 'booking.cancelled';
    case Completed = 'booking.completed';
    case NoShow = 'booking.no_show';

    /** The booking state this outcome describes, where the two are the same record. */
    public function bookingState(): ?BookingState
    {
        return match ($this) {
            self::Requested => BookingState::Requested,
            self::Confirmed => BookingState::Confirmed,
            self::Declined => BookingState::Declined,
            self::Cancelled => BookingState::Cancelled,
            self::Completed => BookingState::Completed,
            self::NoShow => BookingState::NoShow,
            default => null,
        };
    }
}
