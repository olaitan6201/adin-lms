<?php

use App\Http\Controllers\GuardianPermissionController;
use App\Http\Controllers\GuardianProgressController;
use App\Http\Controllers\GuardianStudentOptionsController;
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
        ->middleware('throttle:60,1')
        ->name('permissions.student-options');
});
