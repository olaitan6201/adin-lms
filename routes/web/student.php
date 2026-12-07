<?php

use App\Http\Controllers\Student\CoursesController;
use App\Http\Controllers\Student\OverviewController;
use Illuminate\Support\Facades\Route;

// /student/downloads and /student/check-in stay in routes/web/learning.php, which owns them.
Route::middleware(['auth', 'student'])->prefix('student')->name('student.')->group(function (): void {
    Route::get('overview', OverviewController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('overview');
    Route::get('courses', CoursesController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('courses');
});
