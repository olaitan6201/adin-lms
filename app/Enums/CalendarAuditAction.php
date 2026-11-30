<?php

namespace App\Enums;

/**
 * Audit outcomes for institutional calendar dates recorded from the admin desk.
 */
enum CalendarAuditAction: string
{
    case EventRecorded = 'calendar.event.recorded';
}
