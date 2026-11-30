<?php

namespace App\Enums;

/** Severity carried by a finding raised from a failed compliance check. */
enum QualityFindingSeverity: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function dot(): string
    {
        return match ($this) {
            self::High => 'bg-rose-500',
            self::Medium => 'bg-amber-500',
            self::Low => 'bg-ink-300',
        };
    }

    /** Sort weight so the highest severity finding is reviewed first. */
    public function weight(): int
    {
        return match ($this) {
            self::High => 0,
            self::Medium => 1,
            self::Low => 2,
        };
    }
}
