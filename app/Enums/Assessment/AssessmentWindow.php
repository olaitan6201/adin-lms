<?php

namespace App\Enums\Assessment;

use Carbon\CarbonImmutable;

enum AssessmentWindow: string
{
    case Scheduled = 'scheduled';
    case Open = 'open';
    case Closed = 'closed';

    public static function between(CarbonImmutable $opensAt, CarbonImmutable $closesAt, CarbonImmutable $now): self
    {
        return match (true) {
            $now->lt($opensAt) => self::Scheduled,
            $now->gt($closesAt) => self::Closed,
            default => self::Open,
        };
    }
}
