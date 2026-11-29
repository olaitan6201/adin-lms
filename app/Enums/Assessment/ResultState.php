<?php

namespace App\Enums\Assessment;

enum ResultState: string
{
    case Computed = 'computed';
    case CorrectionRequested = 'correction_requested';
    case Approved = 'approved';
    case Published = 'published';

    /**
     * The released flag comes from the Grade::published() scope so the desk cannot offer a sheet
     * the result endpoint would refuse.
     */
    public static function for(ModerationStatus $status, bool $released): self
    {
        if ($released) {
            return self::Published;
        }

        return match ($status) {
            ModerationStatus::CorrectionRequested => self::CorrectionRequested,
            ModerationStatus::Approved => self::Approved,
            ModerationStatus::Pending => self::Computed,
        };
    }
}
