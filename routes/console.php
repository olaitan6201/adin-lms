<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('assessments:expire')->everyMinute()->withoutOverlapping();
Schedule::command('community:notify')->everyMinute()->withoutOverlapping();
Schedule::command('learning:hold-classes')->everyMinute()->withoutOverlapping();
Schedule::command('proctor:purge')->hourly()->withoutOverlapping();

// `portal:hydrate` and the placement handover that follows it are deliberately absent: an inbound institutional
// feed is dialled on an operator's schedule, not on this file's, and the window that starts it is named in
// config/portal.php. See App\Services\Portal\PortalSyncSchedule, registered by bootstrap/app.php.
