<?php

use App\Http\Controllers\CalendarController;
use App\Http\Controllers\InsightController;
use App\Http\Controllers\LecturerWorkloadController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:30,1,insights'])->name('insights.')->group(function (): void {
    Route::get('/dashboard', [InsightController::class, 'dashboard'])->name('dashboard');
    Route::get('/calendar', CalendarController::class)->middleware('cache.headers:private;no_store')->name('calendar');
});

Route::middleware(['auth', 'throttle:30,1,insights'])->prefix('reports')->controller(ReportController::class)->name('insights.')->group(function (): void {
    Route::get('/', 'page')->name('reports');
    Route::get('/export/{format}', 'export')->middleware('throttle:exports')->name('export');
});

Route::middleware(['auth', 'throttle:30,1,workload'])->prefix('workload')->controller(LecturerWorkloadController::class)->name('workload.')->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('classes/{offering}', 'show')->whereUuid('offering')->name('show');
});
