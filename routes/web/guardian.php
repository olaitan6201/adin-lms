<?php

use App\Http\Controllers\GuardianPermissionController;
use App\Http\Controllers\GuardianProgressController;
use App\Http\Controllers\GuardianStudentOptionsController;
use App\Http\Controllers\Settings\NotificationSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('guardian')->name('guardian.')->group(function (): void {
    Route::get('/', [GuardianProgressController::class, 'index'])->name('index');
    Route::get('students/{student}/progress', GuardianProgressController::class)
        ->whereUuid('student')->name('progress');

    Route::prefix('permissions')->controller(GuardianPermissionController::class)->group(function (): void {
        Route::get('/', 'index')->name('permissions.index');
        Route::post('/', 'store')->name('permissions.store');
        Route::delete('{access}', 'destroy')->whereUuid('access')->name('permissions.destroy');
    });
    Route::get('permissions/student-options', GuardianStudentOptionsController::class)
        ->middleware('throttle:60,1,guardian')
        ->name('permissions.student-options');

    Route::prefix('settings/notifications')->name('settings.notifications.')
        ->middleware('cache.headers:private;no_store')
        ->controller(NotificationSettingsController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::put('/', 'update')->middleware('throttle:20,1,guardian')->name('update');
            Route::post('test', 'test')->middleware('throttle:6,1,guardian.test')->name('test');
            Route::delete('devices', 'destroyDevices')->middleware('throttle:6,1,guardian.devices')->name('devices.destroy');
        });
});
