<?php

use App\Http\Controllers\Assessment\PeerReviewController;
use App\Http\Controllers\Assessment\PeerReviewDeskController;
use Illuminate\Support\Facades\Route;

/**
 * Peer review, both sides of it, in one module.
 *
 * The staff half hangs off the assignment it configures and is authorised by the marking entitlement that already
 * owns the script, because reading a review means reading a named learner's work. The learner half hangs off the
 * booking: the only person who can act on a review is the enrolment the pairing addressed it to, so each write is
 * gated on the review itself rather than on a role. Scores written here never reach `assessment_scores` — the mark
 * a learner sees still comes from routes/web/assessments.php.
 */
Route::middleware('auth')->group(function (): void {
    Route::prefix('assignments/{assignment}/peer-review')->name('assignments.peer-reviews.')->group(
        function (): void {
            Route::get('/', [PeerReviewDeskController::class, 'index'])
                ->whereUuid('assignment')
                ->middleware('cache.headers:private;no_store')
                ->name('index');
            Route::post('/', [PeerReviewDeskController::class, 'configure'])
                ->whereUuid('assignment')
                ->middleware('throttle:20,1,peer-review')
                ->name('configure');
            Route::post('assign', [PeerReviewDeskController::class, 'assign'])
                ->whereUuid('assignment')
                ->middleware('throttle:10,1,peer-review.assign')
                ->name('assign');
        },
    );

    Route::prefix('peer-reviews')->name('peer-reviews.')->controller(PeerReviewController::class)->group(
        function (): void {
            Route::get('{review}', 'show')
                ->whereUuid('review')
                ->middleware(['can:reads,review', 'cache.headers:private;no_store'])
                ->name('show');
            Route::get('{review}/files/{file}', 'file')
                ->whereUuid(['review', 'file'])
                ->middleware(['can:reads,review', 'cache.headers:private;no_store'])
                ->name('files');
            Route::post('{review}', 'submit')
                ->whereUuid('review')
                ->middleware(['can:reviews,review', 'throttle:20,1,peer-review'])
                ->name('submit');
            Route::post('{review}/decline', 'decline')
                ->whereUuid('review')
                ->middleware(['can:reviews,review', 'throttle:20,1,peer-review'])
                ->name('decline');
        },
    );
});
