<?php

namespace App\Enums;

/**
 * The lifecycle of one student's request for a lecturer's time.
 *
 * `Cancelled` may return to `Requested` because a booking row is unique per slot and student, so a
 * learner who changes their mind reopens the same row rather than leaving a second history behind.
 */
enum BookingState: string
{
    case Requested = 'requested';
    case Confirmed = 'confirmed';
    case Declined = 'declined';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    case NoShow = 'no_show';

    /** A seat against the slot's capacity is held while the booking sits in this state. */
    public function holdsSeat(): bool
    {
        return $this === self::Requested || $this === self::Confirmed;
    }

    /**
     * The only states this booking may move to. Anything outside the set is refused at the write
     * boundary, which keeps a declined or completed meeting from being quietly reopened.
     *
     * @return list<self>
     */
    public function nextStates(): array
    {
        return match ($this) {
            self::Requested => [self::Confirmed, self::Declined, self::Cancelled],
            self::Confirmed => [self::Completed, self::NoShow, self::Cancelled],
            self::Cancelled => [self::Requested],
            default => [],
        };
    }

    public function canTransitionTo(self $state): bool
    {
        return in_array($state, $this->nextStates(), true);
    }

    /** The words the register and the desk show for this state. */
    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Requested',
            self::Confirmed => 'Confirmed',
            self::Declined => 'Declined',
            self::Cancelled => 'Cancelled',
            self::Completed => 'Completed',
            self::NoShow => 'No show',
        };
    }

    /** Badge tone used by the booking desks for this state. */
    public function tone(): string
    {
        return match ($this) {
            self::Requested => 'sky',
            self::Confirmed => 'emerald',
            self::Declined => 'rose',
            self::Cancelled => 'slate',
            self::Completed => 'emerald',
            self::NoShow => 'amber',
        };
    }
}
