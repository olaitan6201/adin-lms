<?php

use App\Http\Controllers\Academics\AcademicHierarchyController;
use App\Http\Controllers\Academics\CurriculumCatalogueController;
use App\Http\Controllers\Academics\CurriculumDecisionController;
use App\Http\Controllers\Academics\CurriculumEditorController;
use App\Http\Controllers\Academics\OfferingDeliveryController;
use App\Http\Controllers\Academics\OutcomeMappingController;
use App\Http\Controllers\Academics\OutcomeStatementController;
use App\Services\Academics\HierarchyChanges;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('academics')->name('academics.')->group(function (): void {
    Route::controller(AcademicHierarchyController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/departments/{department}', 'index')->whereUuid('department')->name('department');
        Route::delete('/departments/{department}', 'destroy')
            ->whereUuid('department')
            ->can('manage-academic-structure')
            ->name('departments.destroy');
        Route::post('/organisation/{kind}', 'store')
            ->whereIn('kind', HierarchyChanges::KINDS)
            ->can('manage-academic-structure')
            ->name('organisation.store');
        Route::patch('/organisation/{kind}/{record}', 'update')->whereUuid('record')
            ->whereIn('kind', HierarchyChanges::KINDS)
            ->can('manage-academic-structure')
            ->name('organisation.update');
    });

    Route::controller(CurriculumCatalogueController::class)->prefix('curriculum')->group(function (): void {
        Route::get('/{version?}', 'index')->whereUuid('version')->name('curriculum.show');
    });

    Route::controller(CurriculumEditorController::class)->prefix('curriculum')->name('curriculum.')
        ->middleware('can:edit-academic-core')->group(function (): void {
            Route::post('/{version}/entries', 'store')->whereUuid('version')->name('entries.store');
            Route::patch('/{version}/entries/{entry}', 'update')
                ->whereUuid(['version', 'entry'])->name('entries.update');
            Route::post('/{version}/entries/{entry}/prerequisites', 'prerequisite')
                ->whereUuid(['version', 'entry'])->name('entries.prerequisites.store');
            Route::post('/{version}/fork', 'fork')->whereUuid('version')->name('fork');
        });

    Route::controller(OutcomeStatementController::class)->prefix('curriculum')->name('curriculum.')
        ->middleware('can:edit-academic-core')->group(function (): void {
            Route::post('/{version}/programme-outcomes', 'storeProgramme')
                ->whereUuid('version')->name('outcomes.programme.store');
            Route::patch('/{version}/programme-outcomes/{outcome}', 'updateProgramme')
                ->whereUuid(['version', 'outcome'])->name('outcomes.programme.update');
            Route::post('/{version}/entries/{entry}/course-outcomes', 'storeCourse')
                ->whereUuid(['version', 'entry'])->name('outcomes.course.store');
            Route::patch('/{version}/course-outcomes/{outcome}', 'updateCourse')
                ->whereUuid(['version', 'outcome'])->name('outcomes.course.update');
        });

    Route::controller(OutcomeMappingController::class)->prefix('curriculum')->name('curriculum.')
        ->middleware('can:map-outcomes')->group(function (): void {
            Route::post('/{version}/outcome-mappings', 'store')->whereUuid('version')->name('outcome-mappings.store');
            Route::patch('/{version}/outcome-mappings/{mapping}', 'update')
                ->whereUuid(['version', 'mapping'])->name('outcome-mappings.update');
            Route::delete('/{version}/outcome-mappings/{mapping}', 'destroy')
                ->whereUuid(['version', 'mapping'])->name('outcome-mappings.destroy');
        });

    Route::controller(CurriculumDecisionController::class)->group(function (): void {
        Route::post('/curriculum/{version}/{action}', 'curriculum')->whereUuid('version')
            ->whereIn('action', ['review', 'approve'])->name('curriculum.decision');
        Route::post('/course-revisions/{revision}/{action}', 'revision')->whereUuid('revision')
            ->whereIn('action', ['review', 'approve'])->name('revisions.decision');
    });

    Route::controller(OfferingDeliveryController::class)->prefix('delivery')->group(function (): void {
        Route::get('/', 'index')->name('delivery');
        Route::post('/{offering}/{action}', 'change')->whereUuid('offering')
            ->whereIn('action', ['prepare', 'publish', 'unpublish', 'archive', 'copy'])->name('delivery.change');
    });
});
