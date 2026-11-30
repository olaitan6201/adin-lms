<?php

namespace App\Enums;

enum CalendarEventKind: string
{
    case Teaching = 'Teaching';
    case Deadline = 'Deadline';
    case Examination = 'Examination';

    /** Badge tone used by the shared calendar for this kind. */
    public function tone(): string
    {
        return match ($this) {
            self::Teaching => 'sky',
            self::Deadline => 'amber',
            self::Examination => 'rose',
        };
    }
}
