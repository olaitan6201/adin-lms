<?php

namespace App\Enums;

/**
 * Audited outcomes on the notification settings desk.
 */
enum NotificationAuditAction: string
{
    case PreferencesSaved = 'notifications.preferences.saved';
    case TestQueued = 'notifications.test.queued';
    case DevicesSignedOut = 'notifications.devices.signed_out';
}
