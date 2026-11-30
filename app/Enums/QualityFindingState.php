<?php

namespace App\Enums;

/** Persisted state of a compliance finding; closure is a recorded human action. */
enum QualityFindingState: string
{
    case Open = 'open';
    case Acknowledged = 'acknowledged';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Acknowledged => 'Acknowledged',
            self::Resolved => 'Resolved',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Open => 'amber',
            self::Acknowledged => 'sky',
            self::Resolved => 'emerald',
        };
    }

    /** Sort weight so a finding still needing a decision is reviewed before a closed one. */
    public function weight(): int
    {
        return match ($this) {
            self::Open => 0,
            self::Acknowledged => 1,
            self::Resolved => 2,
        };
    }

    /** The next decision a reviewer may take, or null once the finding is closed. */
    public function next(): ?self
    {
        return match ($this) {
            self::Open => self::Acknowledged,
            self::Acknowledged => self::Resolved,
            self::Resolved => null,
        };
    }

    public function actionLabel(): ?string
    {
        return match ($this->next()) {
            self::Acknowledged => 'Acknowledge',
            self::Resolved => 'Close finding',
            null => null,
        };
    }
}
