<?php

use App\Http\Controllers\Student\AssignmentsController;
use App\Http\Controllers\Student\CoursesController;
use App\Http\Controllers\Student\ExamsController;
use App\Http\Controllers\Student\OverviewController;
use App\Http\Controllers\Student\ResultsController;
use Illuminate\Support\Facades\Route;

// /student/downloads and /student/check-in stay in routes/web/learning.php, which owns them.
Route::middleware(['auth', 'student'])->prefix('student')->name('student.')->group(function (): void {
    Route::get('overview', OverviewController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('overview');
    Route::get('courses', CoursesController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('courses');
    Route::get('assignments', AssignmentsController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('assignments');
    Route::get('exams', ExamsController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('exams');
    Route::get('results', ResultsController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('results');
});
