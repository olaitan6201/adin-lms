<?php

namespace App\Enums;

/**
 * The kinds of date a calendar desk draws.
 *
 * `Booking` is never stored on `calendar_events`: it labels the accepted meetings this learner booked, which
 * reach the desk from the booking rows instead of the institutional register. The staff desk therefore offers
 * only `recordable()`, so a person recording a date cannot write a kind the register cannot own.
 */
enum CalendarEventKind: string
{
    case Teaching = 'Teaching';
    case Deadline = 'Deadline';
    case Examination = 'Examination';
    case Booking = 'Booking';

    /** Badge tone used by the shared calendar for this kind. */
    public function tone(): string
    {
        return match ($this) {
            self::Teaching => 'sky',
            self::Deadline => 'amber',
            self::Examination => 'rose',
            self::Booking => 'emerald',
        };
    }

    /**
     * The kinds an officer may record. A booked meeting exists only as the pair's own record, so it is drawn
     * on the learner's desk and never written on the staff one.
     *
     * @return list<self>
     */
    public static function recordable(): array
    {
        return [self::Teaching, self::Deadline, self::Examination];
    }
}
