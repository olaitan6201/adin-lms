<?php

namespace App\Enums;

enum MfaMethod: string
{
    case Authenticator = 'authenticator';
    case Email = 'email';

    public function label(): string
    {
        return match ($this) {
            self::Authenticator => 'Authenticator app',
            self::Email => 'Email code',
        };
    }

    public function recoveryNotice(): string
    {
        return match ($this) {
            self::Authenticator => 'Backup code accepted. Set up a new authenticator and new backup codes to finish signing in.',
            self::Email => 'Backup code accepted. Verify a new emailed code and set up new backup codes to finish signing in.',
        };
    }
}
