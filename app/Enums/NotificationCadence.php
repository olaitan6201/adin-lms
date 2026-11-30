<?php

namespace App\Enums;

/**
 * How often a notice family is batched for one account. Persisted on
 * notification_preferences.cadence and honoured by the delivery pipeline.
 */
enum NotificationCadence: string
{
    case Immediate = 'immediate';
    case Daily = 'daily';
    case Weekly = 'weekly';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
