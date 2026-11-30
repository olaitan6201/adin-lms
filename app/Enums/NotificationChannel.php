<?php

namespace App\Enums;

/**
 * Delivery channels an account can be reached on. Whether the portal can send on
 * one is a fact owned by App\Services\Notifications\ChannelTransport, not by this
 * enum: a case without a registered transport is a stored preference the outbox
 * honours as soon as one ships. Email stays the first case because it is the only
 * channel a notice leaves the portal on today.
 */
enum NotificationChannel: string
{
    case Email = 'email';
    case Push = 'push';
    case Sms = 'sms';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
