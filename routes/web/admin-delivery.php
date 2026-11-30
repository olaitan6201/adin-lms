<?php

use App\Http\Controllers\Admin\DeliveryIntakeController;
use App\Models\Offering;
use Illuminate\Support\Facades\Route;

/**
 * Delivery-desk intake writes and the lookups they choose from: the hand-registered offering,
 * the registrar roster-feed replay, the term structure copy and the scoped course/choice
 * endpoints behind the pickers. Authority lives in OfferingPolicy through the form requests; the
 * enclosing gate mirrors the desk read routes in routes/web/admin.php, with the same throttle and
 * private no-store conventions the neighbouring admin desks use.
 */
Route::model('offering', Offering::class);

Route::prefix('admin/delivery')->name('admin.delivery')
    ->middleware(['auth', 'admin', 'cache.headers:private;no_store'])
    ->controller(DeliveryIntakeController::class)
    ->group(function (): void {
        Route::middleware('can:manage-delivery-links')->group(function (): void {
            Route::get('intake/options', 'options')->middleware('throttle:60,1')->name('.intake.options');
            Route::get('intake/courses', 'courses')->middleware('throttle:60,1')->name('.intake.courses');
            Route::post('intake', 'store')->middleware('throttle:20,1')->name('.intake');
            Route::post('roster', 'roster')->middleware('throttle:10,1')->name('.roster');
            Route::get('{offering}/copy-sources', 'copySources')->whereUuid('offering')
                ->middleware('throttle:60,1')->name('.copy.sources');
            Route::post('{offering}/copy-structure', 'copyStructure')->whereUuid('offering')
                ->middleware('throttle:20,1')->name('.copy');
        });
    });
