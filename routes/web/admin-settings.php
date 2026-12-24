<?php

use App\Http\Controllers\Settings\NotificationSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/settings/notifications')->name('admin.settings.notifications.')
    ->middleware(['auth', 'admin', 'cache.headers:private;no_store'])->controller(NotificationSettingsController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'update')->middleware('throttle:20,1,admin-settings')->name('update');
        Route::post('test', 'test')->middleware('throttle:6,1,admin-settings.smtp-test')->name('test');
        Route::delete('devices', 'destroyDevices')->middleware('throttle:6,1,admin-settings.devices')->name('devices.destroy');
    });
