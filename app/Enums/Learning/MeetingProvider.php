<?php

namespace App\Enums\Learning;

/**
 * How a class session is joined. Jitsi and Daily rooms play inside the
 * classroom; Meet, Zoom and custom links open with their own provider.
 */
enum MeetingProvider: string
{
    case Jitsi = 'jitsi';
    case Daily = 'daily';
    case Meet = 'meet';
    case Zoom = 'zoom';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::Jitsi => 'Jitsi',
            self::Daily => 'Daily',
            self::Meet => 'Google Meet',
            self::Zoom => 'Zoom',
            self::Custom => 'Custom link',
        };
    }

    public function embeddable(): bool
    {
        return $this === self::Jitsi || $this === self::Daily;
    }

    /** Providers whose link is typed by the officer rather than minted here. */
    public function linked(): bool
    {
        return ! $this->embeddable();
    }
}
