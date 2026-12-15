<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('assessments:expire')->everyMinute()->withoutOverlapping();
Schedule::command('community:notify')->everyMinute()->withoutOverlapping();
Schedule::command('learning:hold-classes')->everyMinute()->withoutOverlapping();
Schedule::command('proctor:purge')->hourly()->withoutOverlapping();
