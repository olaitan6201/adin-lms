<?php

namespace App\Enums;

/**
 * The outcome of one compliance check against one subject. `watch` is reserved for a
 * subject the rule cannot conclude on, never for a check that was not run.
 */
enum QualityCheckState: string
{
    case Pass = 'pass';
    case Watch = 'watch';
    case Fail = 'fail';

    public function label(): string
    {
        return match ($this) {
            self::Pass => 'Pass',
            self::Watch => 'Watch',
            self::Fail => 'Fail',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pass => 'emerald',
            self::Watch => 'amber',
            self::Fail => 'rose',
        };
    }

    /** Sort weight so a failed rule is reviewed before one that merely needs attention. */
    public function weight(): int
    {
        return match ($this) {
            self::Fail => 0,
            self::Watch => 1,
            self::Pass => 2,
        };
    }
}
