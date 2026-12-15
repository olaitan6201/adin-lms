<?php

namespace App\Enums\Assessment;

/**
 * Why the hall holds one webcam frame: the paper had just started, or the sitting's clock ticked.
 *
 * The wire value is the stored `attempt_observations.trigger` string. Nothing here judges a frame or says
 * anything about its content — the two shapes only tell an invigilator which moment in the sitting the
 * frame belongs to, and the words below are the desk's, not the record's.
 */
enum ObservationTrigger: string
{
    case Start = 'start';
    case Interval = 'interval';

    /** The words an invigilator reads for this capture; the stored value never changes with them. */
    public function label(): string
    {
        return match ($this) {
            self::Start => 'Frame when the paper opened',
            self::Interval => 'Frame on the sitting interval',
        };
    }
}
