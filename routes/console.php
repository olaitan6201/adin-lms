<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('assessments:expire')->everyMinute()->withoutOverlapping();
Schedule::command('community:notify')->everyMinute()->withoutOverlapping();
Schedule::command('learning:hold-classes')->everyMinute()->withoutOverlapping();
Schedule::command('proctor:purge')->hourly()->withoutOverlapping();

if ((bool) config('portal.sync.enabled')) {
    $actor = config('portal.sync.actor');
    $arguments = $actor === null || $actor === '' ? [] : ['--actor' => (string) $actor];

    Schedule::command('portal:hydrate', $arguments)
        ->everySixHours()
        ->withoutOverlapping()
        ->onSuccess(function (): void {
            $registrar = config('portal.sync.registrar');

            if ($registrar === null || $registrar === '') {
                return;
            }

            Artisan::call('portal:placements', ['--registrar' => (string) $registrar]);
        });
}
