<?php

use App\Http\Controllers\Assessment\AssessmentSetupController;
use App\Http\Controllers\Assessment\AssignmentController;
use App\Http\Controllers\Assessment\AssignmentInstructionsController;
use App\Http\Controllers\Assessment\AssignmentReturnController;
use App\Http\Controllers\Assessment\CbtFigureController;
use App\Http\Controllers\Assessment\ExamAuthorController;
use App\Http\Controllers\Assessment\ExamIntegrityController;
use App\Http\Controllers\Assessment\ExamSessionController;
use App\Http\Controllers\Assessment\GradebookController;
use App\Http\Controllers\Assessment\ModerationEvidenceController;
use App\Http\Controllers\Assessment\ProctoringController;
use App\Http\Controllers\Assessment\SebConfigController;
use Illuminate\Support\Facades\Route;

/**
 * Course assessment records: the assignment and exam session writes, and the grade evidence rows. The
 * gradebook the learner's assessments come from is set behind the lecturer door, and question bank
 * authoring, examination assembly and the office register live behind the role doors in
 * routes/web/admin.php and routes/web/lecturer-cbt.php.
 */
Route::middleware('auth')->group(function (): void {
    Route::prefix('assessment-items/{item}')->whereUuid('item')->group(function (): void {
        Route::post('assignment', [AssessmentSetupController::class, 'assignment'])->name('assessment.assignment.create');
        Route::post('score', [GradebookController::class, 'score'])->name('assessment.score.record');
    });

    Route::get('cbt/figures/{file}', CbtFigureController::class)
        ->middleware('signed')
        ->whereUuid('file')
        ->name('cbt.figures.show');

    Route::prefix('assignments/{assignment}')->controller(AssignmentController::class)->whereUuid('assignment')
        ->group(function (): void {
            Route::get('/', 'show')->name('assignments.show');
            Route::get('instructions', AssignmentInstructionsController::class)->name('assignments.instructions');
            Route::post('/', 'submit')->name('assignments.submit');
            Route::get('files/{file}', 'download')->whereUuid('file')->middleware('throttle:files')->name('assignments.download');
        });

    Route::prefix('submission-versions/{version}')->whereUuid('version')->group(function (): void {
        Route::post('marks', [AssignmentController::class, 'mark'])->name('assignments.mark');
        Route::post('return', AssignmentReturnController::class)->name('assignments.return');
    });

    Route::prefix('examinations/{exam}')->whereUuid('exam')->group(function (): void {
        Route::post('start', [ExamSessionController::class, 'start'])
            ->middleware('seb')->name('assessment.start');
        // The candidate's acceptance of the hall rules, written before the attempt that needs it exists.
        Route::post('acknowledge', [ExamIntegrityController::class, 'acknowledge'])->name('assessment.acknowledge');
        Route::post('accommodations', [ExamAuthorController::class, 'accommodate'])->name('assessment.accommodate');

        // The Safe Exam Browser settings for this sitting, generated from its stored policy. Neither door
        // carries the `seb` gate: the file is what a candidate needs before the browser can answer with it.
        // The candidate door is throttled because it is the address a page offers as a launch link, and the
        // staff door rides the permission that already reads the conditions.
        Route::prefix('seb')->controller(SebConfigController::class)->group(function (): void {
            Route::get('config', 'config')->middleware('throttle:20,1,assessments')->name('assessment.seb.config');
            Route::get('desk', 'desk')->name('assessment.integrity.seb.config');
        });

        Route::prefix('integrity')->controller(ExamIntegrityController::class)->group(function (): void {
            Route::get('/', 'show')->name('assessment.integrity');
            Route::post('/', 'configure')->name('assessment.integrity.configure');
            Route::post('signals/{signal}/review', 'review')->whereUuid('signal')->name('assessment.integrity.review');
        });
    });

    Route::prefix('attempts/{attempt}')->whereUuid('attempt')->group(function (): void {
        // A sitting that requires SEB is sat inside it or not at all, so every candidate door on the attempt
        // carries the gate. Reading and marking the paper stay open to an ordinary browser: a marker has no
        // exam key, and the script is not a candidate surface.
        Route::get('/', [ExamSessionController::class, 'show'])->middleware('seb')->name('assessment.paper');
        Route::put('answers/{question}', [ExamSessionController::class, 'save'])
            ->middleware('seb')->whereUuid('question')->name('assessment.save');
        Route::post('finish', [ExamSessionController::class, 'finish'])->middleware('seb')->name('assessment.finish');
        Route::get('review', [ExamAuthorController::class, 'script'])->name('assessment.script');
        Route::post('review', [ExamAuthorController::class, 'mark'])->name('assessment.mark');
        // One endpoint carries every hall observation the paper makes: a hidden page, a fullscreen exit, a
        // refused copy. The budget has to clear the burst a strict hall can produce, because a signal the
        // route turns away is a breach the tally never sees.
        Route::post('visibility-signal', [ExamIntegrityController::class, 'signal'])
            ->middleware(['seb', 'throttle:60,1,assessments'])->name('assessment.integrity.signal');
        // One webcam frame per tick while the sitting has armed the camera. The budget matches the signal
        // route's: the page posts a frame on the same heartbeat, and a refused upload is a gap on the desk.
        Route::post('observations', [ProctoringController::class, 'store'])
            ->middleware(['seb', 'throttle:60,1,assessments'])->name('assessment.proctoring.store');
    });

    // The read door for one stored frame, listed by the integrity desk. No cache may hold a candidate's
    // face, so the bytes travel private and no-store to the one reader the mark gate accepted.
    Route::get('assessment/integrity/observations/{observation}', [ProctoringController::class, 'show'])
        ->whereUuid('observation')
        ->middleware('cache.headers:private;no_store;max_age=0')
        ->name('assessment.integrity.observation');

    Route::controller(GradebookController::class)->whereUuid(['grade', 'book', 'enrolment'])->group(function (): void {
        Route::get('grades/{grade}/evidence', ModerationEvidenceController::class)->name('assessment.evidence');
        Route::post('gradebooks/{book}/compute/{enrolment}', 'compute')->name('assessment.compute');
        Route::post('grades/{grade}/review', 'review')->name('assessment.moderate');
        Route::get('grades/{grade}/sheet', 'sheet')->middleware('throttle:exports')->name('assessment.sheet');
    });
});
