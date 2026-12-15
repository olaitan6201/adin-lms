<?php

namespace App\Enums\Assessment;

/**
 * Where a booked peer review stands. A booking is made before the reviewer acts on it, so the states describe
 * the reviewer's side of the pair rather than the work: waiting, written, refused, or out of time.
 */
enum PeerReviewState: string
{
    case Assigned = 'assigned';
    case Submitted = 'submitted';
    case Declined = 'declined';
    case Expired = 'expired';

    /** Whether the row still expects something from the reviewer. */
    public function outstanding(): bool
    {
        return $this === self::Assigned;
    }

    /**
     * Whether the row still stands as one of the reviewers the plan asked for. A refused booking is not cover:
     * the author is left short of a reader, so the next pairing run books somebody else. A booking that ran out
     * of time is cover — the window shut on it, and re-pairing could only book a row that shuts the same way.
     */
    public function covers(): bool
    {
        return $this !== self::Declined;
    }

    /** Words the desk prints for this state, the only place this copy lives. */
    public function label(): string
    {
        return match ($this) {
            self::Assigned => 'Assigned',
            self::Submitted => 'Written',
            self::Declined => 'Declined',
            self::Expired => 'Closed',
        };
    }
}
