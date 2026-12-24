<?php

use App\Http\Controllers\Admin\DeliveryAllocationController;
use App\Http\Controllers\Admin\DeliveryIntakeController;
use App\Models\Offering;
use Illuminate\Support\Facades\Route;

/**
 * Delivery-desk writes and the lookups they choose from: the hand-registered offering, the
 * registrar roster-feed replay, the term structure copy, the instructor allocation and the scoped
 * course/copy-source/lecturer endpoints behind the pickers. Authority lives in OfferingPolicy and
 * the form requests; the enclosing gate mirrors the desk read routes in routes/web/admin.php, with
 * the same throttle and private no-store conventions the neighbouring admin desks use. The closed
 * choice lists a draft needs are served with the desk props, so no lookup endpoint backs them.
 */
Route::model('offering', Offering::class);

Route::prefix('admin/delivery')->name('admin.delivery')
    ->middleware(['auth', 'admin', 'cache.headers:private;no_store'])
    ->controller(DeliveryIntakeController::class)
    ->group(function (): void {
        Route::middleware('can:manage-delivery-links')->group(function (): void {
            Route::get('intake/courses', 'courses')->middleware('throttle:60,1,admin-delivery')->name('.intake.courses');
            Route::post('intake', 'store')->middleware('throttle:20,1,admin-delivery')->name('.intake');
            Route::post('roster', 'roster')->middleware('throttle:10,1,admin-delivery.roster-import')->name('.roster');
            Route::get('{offering}/copy-sources', 'copySources')->whereUuid('offering')
                ->middleware('throttle:60,1,admin-delivery')->name('.copy.sources');
            Route::post('{offering}/copy-structure', 'copyStructure')->whereUuid('offering')
                ->middleware('throttle:20,1,admin-delivery')->name('.copy');
        });
    });

Route::prefix('admin/delivery')->name('admin.delivery')
    ->middleware(['auth', 'admin', 'cache.headers:private;no_store'])
    ->controller(DeliveryAllocationController::class)
    ->group(function (): void {
        // Naming who teaches an offering is a staffing duty, so the form request asks for staff
        // management on top of the desk gate that every delivery write already carries.
        Route::middleware('can:manage-delivery-links')->group(function (): void {
            Route::get('lecturers', 'options')->middleware('throttle:60,1,admin-delivery')->name('.lecturers');
            Route::post('{offering}/allocations', 'store')->whereUuid('offering')
                ->middleware('throttle:20,1,admin-delivery')->name('.allocations');
        });
    });
