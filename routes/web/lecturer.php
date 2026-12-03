<?php

use App\Http\Controllers\Lecturer\AllocationRequestController;
use App\Http\Controllers\Lecturer\ClassroomAttendanceController;
use App\Http\Controllers\Lecturer\ClassroomController;
use App\Http\Controllers\Lecturer\ClassroomLookupController;
use App\Http\Controllers\Lecturer\ClassroomRecordingController;
use App\Http\Controllers\Lecturer\CoursesController;
use App\Http\Controllers\Lecturer\CourseWorkspaceController;
use App\Http\Controllers\Lecturer\OverviewController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'lecturer'])->prefix('lecturer')->name('lecturer.')->group(function (): void {
    Route::get('overview', OverviewController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('overview');
    Route::get('courses', CoursesController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('courses');
    Route::get('courses/{offering}', CourseWorkspaceController::class)
        ->whereUuid('offering')
        ->middleware('cache.headers:private;no_store')
        ->name('courses.show');
    Route::get('classroom', [ClassroomController::class, 'index'])
        ->middleware('cache.headers:private;no_store')
        ->name('classroom');

    Route::prefix('classroom')->name('classroom.')->group(function (): void {
        Route::get('offerings', [ClassroomLookupController::class, 'offerings'])
            ->middleware('throttle:60,1')
            ->name('offerings');
        Route::get('offerings/{offering}/recordings', [ClassroomLookupController::class, 'recordings'])
            ->whereUuid('offering')
            ->middleware('throttle:60,1')
            ->name('recordings');
        Route::get('sessions/{session}/register-data', [ClassroomAttendanceController::class, 'data'])
            ->whereUuid('session')
            ->middleware('throttle:60,1')
            ->name('register.data');
        Route::post('sessions/{session}/register', [ClassroomAttendanceController::class, 'store'])
            ->whereUuid('session')
            ->middleware('throttle:30,1')
            ->name('register.store');
        Route::post('sessions/{session}/register/code', [ClassroomAttendanceController::class, 'code'])
            ->whereUuid('session')
            ->middleware('throttle:30,1')
            ->name('register.code');
        Route::post('sessions/{session}/recording', [ClassroomRecordingController::class, 'store'])
            ->whereUuid('session')
            ->middleware('throttle:30,1')
            ->name('attach');
        Route::post('{session?}', [ClassroomController::class, 'store'])
            ->whereUuid('session')
            ->middleware('throttle:30,1')
            ->name('store');
    });

    Route::prefix('allocations')->name('allocations.')->group(function (): void {
        Route::get('offerings', [AllocationRequestController::class, 'options'])
            ->middleware('throttle:60,1')
            ->name('offerings');
        Route::post('requests', [AllocationRequestController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('store');
    });
});
