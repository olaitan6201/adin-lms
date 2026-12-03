<?php

use App\Http\Controllers\Lecturer\ClassroomController;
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
    Route::get('classroom', ClassroomController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('classroom');
});
