<?php

use App\Http\Controllers\Lecturer\CbtDeskController;
use App\Http\Controllers\Lecturer\CbtLookupController;
use App\Http\Controllers\Lecturer\CbtSchedulingController;
use Illuminate\Support\Facades\Route;

/**
 * The lecturer CBT examinations desk: the banks, sittings, integrity log and the question writes a
 * lecturer reaches through the offerings they actually deliver, and the scheduling drawer that opens a
 * sitting on one of them.
 *
 * Split from routes/web/lecturer.php to keep that module inside the review length limit. The
 * surrounding gate, naming, throttle and private no-store conventions are unchanged, so every
 * `lecturer.cbt*` URL and route name resolves exactly as it did inline. Authority lives in
 * LecturerCbtScope, the offering policies and the lecturer form requests, not here.
 */
Route::middleware(['auth', 'lecturer'])->prefix('lecturer')->name('lecturer.')->group(function (): void {
    Route::get('cbt', [CbtDeskController::class, 'index'])
        ->middleware('cache.headers:private;no_store')
        ->name('cbt');

    Route::prefix('cbt')->name('cbt.')->controller(CbtDeskController::class)->group(function (): void {
        Route::get('courses', 'courses')->middleware('throttle:60,1,lecturer-cbt')->name('courses');
        Route::get('banks/{bank}', 'bank')
            ->whereUuid('bank')
            ->middleware('cache.headers:private;no_store')
            ->name('banks.show');
        Route::get('examinations/{examination}', 'examination')
            ->whereUuid('examination')
            ->middleware('cache.headers:private;no_store')
            ->name('examinations.show');
        Route::post('questions', 'storeQuestion')->middleware('throttle:30,1,lecturer-cbt')->name('questions.store');
        Route::put('questions/{question}', 'updateQuestion')
            ->whereUuid('question')
            ->middleware('throttle:30,1,lecturer-cbt')
            ->name('questions.update');
        Route::post('figures', 'storeFigure')->middleware('throttle:30,1,lecturer-cbt')->name('figures');
    });

    Route::prefix('cbt')->name('cbt.')->controller(CbtLookupController::class)->group(function (): void {
        Route::get('offerings', 'offerings')->middleware('throttle:60,1,lecturer-cbt')->name('offerings');
        Route::get('items', 'items')->middleware('throttle:60,1,lecturer-cbt')->name('items');
        Route::get('banks', 'banks')->middleware('throttle:60,1,lecturer-cbt')->name('banks');
        Route::get('paper', 'paper')->middleware('throttle:60,1,lecturer-cbt')->name('paper');
    });

    Route::prefix('cbt')->name('cbt.')->controller(CbtSchedulingController::class)->group(function (): void {
        Route::get('blueprint', 'blueprint')->middleware('throttle:60,1,lecturer-cbt')->name('blueprint');
        Route::post('banks/copy', 'copyBank')->middleware('throttle:10,1,lecturer-cbt.bank-copy')->name('banks.copy');
        Route::post('examinations', 'storeExamination')->middleware('throttle:30,1,lecturer-cbt')->name('examinations.store');
    });
});
