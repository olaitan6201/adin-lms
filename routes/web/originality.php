<?php

use App\Http\Controllers\Integrity\OriginalityReportController;
use Illuminate\Support\Facades\Route;

/**
 * Assignment originality: the report a marker reads about one hand-in.
 *
 * One read endpoint lives here, and it is authorised by the marking entitlement rather than by a role name,
 * because a similarity report describes a named learner's script as plainly as the script does. The engine
 * itself runs in a queued job dispatched from `SubmissionIntake`; nothing on this route can start a check,
 * so reading a report cannot be turned into work an attacker queues.
 */
Route::middleware('auth')->group(function (): void {
    Route::get('submission-versions/{version}/originality', OriginalityReportController::class)
        ->whereUuid('version')
        ->middleware('cache.headers:private;no_store')
        ->name('originality.show');
});
