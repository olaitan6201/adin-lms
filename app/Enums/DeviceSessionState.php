<?php

namespace App\Enums;

/**
 * Where a live web session stands for the person reading the device list.
 * Derived from auth_sessions, never stored on its own.
 */
enum DeviceSessionState: string
{
    case CurrentSession = 'current_session';
    case SignedIn = 'signed_in';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
