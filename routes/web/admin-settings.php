<?php

use App\Http\Controllers\Admin\Settings\NotificationSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/settings/notifications')->name('admin.settings.notifications.')
    ->middleware(['auth', 'admin', 'cache.headers:private;no_store'])->controller(NotificationSettingsController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'update')->middleware('throttle:20,1')->name('update');
        Route::post('test', 'test')->middleware('throttle:6,1')->name('test');
        Route::delete('devices', 'destroyDevices')->middleware('throttle:6,1')->name('devices.destroy');
    });
