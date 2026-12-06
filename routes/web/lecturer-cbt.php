<?php

use App\Http\Controllers\Lecturer\CbtDeskController;
use Illuminate\Support\Facades\Route;

/**
 * The lecturer CBT examinations desk: the banks, examinations, blueprint, integrity log and the
 * question and schedule writes a lecturer reaches through the offerings they actually deliver.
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
        Route::get('courses', 'courses')->middleware('throttle:60,1')->name('courses');
        Route::get('items', 'items')->middleware('throttle:60,1')->name('items');
        Route::get('blueprint', 'blueprint')->middleware('throttle:60,1')->name('blueprint');
        Route::get('banks/{bank}', 'bank')
            ->whereUuid('bank')
            ->middleware('cache.headers:private;no_store')
            ->name('banks.show');
        Route::get('examinations/{examination}', 'examination')
            ->whereUuid('examination')
            ->middleware('cache.headers:private;no_store')
            ->name('examinations.show');
        Route::post('questions', 'storeQuestion')->middleware('throttle:30,1')->name('questions.store');
        Route::put('questions/{question}', 'updateQuestion')
            ->whereUuid('question')
            ->middleware('throttle:30,1')
            ->name('questions.update');
        Route::post('figures', 'storeFigure')->middleware('throttle:30,1')->name('figures');
        Route::post('examinations', 'storeExamination')->middleware('throttle:30,1')->name('examinations.store');
    });
});
