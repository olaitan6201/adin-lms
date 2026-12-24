<?php

use App\Http\Controllers\Student\AssignmentsController;
use App\Http\Controllers\Student\CommunicationController;
use App\Http\Controllers\Student\CourseOptionsController;
use App\Http\Controllers\Student\CoursePlayerController;
use App\Http\Controllers\Student\CoursesController;
use App\Http\Controllers\Student\DownloadsController;
use App\Http\Controllers\Student\ExamsController;
use App\Http\Controllers\Student\OverviewController;
use App\Http\Controllers\Student\ResultsController;
use App\Http\Controllers\Student\ResultSheetController;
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
    // The checklist switcher's lookup: a learner picks a reference, and the register revalidates it on build.
    Route::get('courses/options', CourseOptionsController::class)
        ->middleware('throttle:60,1,student')
        ->name('courses.options');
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
    // The header's Download result sheet control: the learner's own aggregate sheet, released rows only.
    Route::get('results/sheet', ResultSheetController::class)
        ->middleware(['cache.headers:private;no_store', 'throttle:exports'])
        ->name('results.sheet');
    Route::get('downloads', DownloadsController::class)
        ->middleware(['cache.headers:private;no_store', 'throttle:exports'])
        ->name('downloads');
    // One screen for the three things a learner is communicated through: course forums, their own study
    // groups and private messages. Writing still happens on the board and discussion pages this page links to.
    Route::get('communication', CommunicationController::class)
        ->middleware('cache.headers:private;no_store')
        ->name('communication');
});
