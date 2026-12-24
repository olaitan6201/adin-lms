<?php

use App\Http\Controllers\CourseSearchController;
use App\Http\Controllers\Learning\ClassQuestionController;
use App\Http\Controllers\Learning\ClassroomController;
use App\Http\Controllers\Learning\ContentController;
use App\Http\Controllers\Learning\RegisterController;
use App\Http\Controllers\Learning\RevisionController;
use App\Http\Controllers\Learning\TeachingPlanController;
use App\Http\Controllers\OfferingRosterController;
use App\Http\Controllers\ScormRuntime\ReadingController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

/**
 * The course content desk, shared by the staff who publish it and the learners who read it. A learner's
 * own screens — the register, the player, the downloads — are registered in routes/web/student.php.
 */
Route::middleware('auth')->group(function (): void {
    Route::get('offerings/{offering}/roster', OfferingRosterController::class)
        ->whereUuid('offering')->name('offerings.roster');
    Route::get('search', CourseSearchController::class)->name('mobile.search');
});

Route::middleware('auth')->prefix('courses/{offering}/learning')->name('learning.')
    ->whereUuid(['offering', 'lesson', 'material', 'version', 'session'])->group(function (): void {
        Route::get('/', [ContentController::class, 'index'])->name('index');
        Route::prefix('teaching-plan')->controller(TeachingPlanController::class)->group(function (): void {
            Route::get('/', 'show')->name('plan');
            Route::post('/', 'submit')->name('plan.submit');
            Route::post('{plan}/review', 'review')->whereUuid('plan')->name('plan.review');
        });
        Route::post('lessons/{lesson?}', [ContentController::class, 'save'])->name('lessons.save');
        Route::post('lessons/{lesson}/complete', [ContentController::class, 'complete'])->name('complete');
        Route::post('lessons/{lesson}/materials/{material?}', [RevisionController::class, 'store'])->name('revisions.store');
        // The two ways a stored file leaves the private disk. `download` is a file to keep and is throttled
        // like every other file door; `stream` is the player's own source, signed so it expires with the visit.
        Route::get('files/{version}', [RevisionController::class, 'download'])
            ->middleware('throttle:60,1,learning')
            ->name('download');
        Route::get('files/{version}/stream', [RevisionController::class, 'stream'])
            ->middleware(['signed', 'throttle:60,1,learning'])
            ->name('stream');
        Route::get('classes', [ClassroomController::class, 'index'])->name('classes');
        Route::post('classes/{session?}', [ClassroomController::class, 'save'])->name('classes.save');
        Route::post('classes/{session}/marks', [RegisterController::class, 'store'])->name('marks');
        Route::get('classes/{session}/register', [RegisterController::class, 'export'])->middleware('throttle:exports')->name('export');
        Route::prefix('classes/{session}/questions')->name('questions.')->controller(ClassQuestionController::class)
            ->whereUuid(['offering', 'session'])->middleware('cache.headers:private;no_store')->group(function (): void {
                Route::get('/', 'index')->middleware('throttle:60,1,learning')->name('index');
                Route::post('/', 'store')->middleware('throttle:20,1,learning')->name('store');
                Route::patch('{question}', 'update')->whereUuid('question')->middleware('throttle:30,1,learning')->name('update');
            });
    });

Route::middleware(['auth', 'throttle:60,1,learning'])->prefix('courses/{offering}/scorm')
    ->whereUuid('offering')->name('scorm.')->controller(ReadingController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:10,1,learning.scorm-package')->name('store');
        Route::post('{package}/launch', 'launch')->whereUuid('package')->name('launch');
        Route::post('{package}/progress', 'save')->whereUuid('package')->name('save');
    });

Route::post('learning-bridge/offerings/{offering}/classes/{session}/check-ins', [RegisterController::class, 'provider'])
    ->whereUuid(['offering', 'session'])
    ->withoutMiddleware(PreventRequestForgery::class)
    ->middleware('throttle:120,1,learning')->name('learning.provider');
