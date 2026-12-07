<?php

use App\Http\Controllers\Student\AssignmentsController;
use App\Http\Controllers\Student\CheckInController;
use App\Http\Controllers\Student\CoursePlayerController;
use App\Http\Controllers\Student\CoursesController;
use App\Http\Controllers\Student\DownloadsController;
use App\Http\Controllers\Student\ExamsController;
use App\Http\Controllers\Student\OverviewController;
use App\Http\Controllers\Student\ResultsController;
use Illuminate\Support\Facades\Route;

/**
 * The learner's own screens: every route is a /student URL a signed-in student reads, and every page is
 * a component under resources/js/pages/Student. Records a learner only visits through someone else's
 * desk — the course outline, an assignment, an examination attempt — stay registered with that record.
 */
Route::middleware(['auth', 'student'])->prefix('student')->name('student.')->group(function (): void {
    Route::get('overview', OverviewController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('overview');
    Route::get('courses', CoursesController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('courses');
    Route::get('courses/{offering}', CoursePlayerController::class)
        ->whereUuid('offering')
        ->middleware('cache.headers:private;no_store')
        ->name('courses.play');
    // The player's Mark complete control posts here, so the learner's write stays on the learner's URL.
    Route::post('courses/{offering}/lessons/{lesson}/complete', [CoursePlayerController::class, 'complete'])
        ->whereUuid(['offering', 'lesson'])
        ->name('courses.complete');
    Route::get('assignments', AssignmentsController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('assignments');
    Route::get('exams', ExamsController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('exams');
    Route::get('results', ResultsController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('results');
    Route::get('downloads', DownloadsController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('downloads');

    // A check-in code is a six-character shared secret, so redemption is rate limited.
    Route::prefix('check-in')->name('check-in.')->controller(CheckInController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
    });
});
