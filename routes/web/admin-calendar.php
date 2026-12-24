<?php

use App\Http\Controllers\Admin\CalendarDeskController;
use App\Http\Controllers\Admin\CalendarEventReferenceController;
use App\Models\CalendarEvent;
use Illuminate\Support\Facades\Route;

/**
 * Writes and lookups owned by the calendar desk.
 *
 * The people desk needs nothing here: it already persists through
 * routes/web/admin.php (accounts.store, accounts.status, accounts.access.*). The
 * calendar desk had no create endpoint at all, so the two the desk needs are declared
 * under the same prefix, name prefix and desk gate as its GET route in
 * routes/web/admin.php, with the same throttle and no-store conventions the other admin
 * writes and lookups use. The reference lookup answers the picker that fills the
 * `reference` field, so no operator types a course code from memory.
 */
Route::middleware(['auth', 'admin', 'can:view-admin-calendar', 'cache.headers:private;no_store'])
    ->prefix('admin/calendar')
    ->name('admin.calendar.')
    ->group(function (): void {
        Route::post('events', [CalendarDeskController::class, 'store'])
            ->can('create', CalendarEvent::class)
            ->middleware('throttle:20,1,admin-calendar')
            ->name('events.store');

        Route::get('event-references', CalendarEventReferenceController::class)
            ->can('create', CalendarEvent::class)
            ->middleware('throttle:60,1,admin-calendar')
            ->name('events.references');
    });
