<?php

use App\Enums\PermissionCode;
use App\Http\Controllers\Admin\AdministrationDeskController;
use App\Http\Middleware\OperationsPermission;
use Illuminate\Support\Facades\Route;

/**
 * The administration desk is gated like the operations desks it reads and
 * writes through: an admin-workspace account that also holds operations.manage.
 * All persistence stays on the existing operations and security endpoints.
 */
Route::middleware(['auth', 'admin'])->prefix('admin/administration')->name('admin.administration.')->group(function (): void {
    Route::middleware([OperationsPermission::requiring(PermissionCode::OperationsManage), 'cache.headers:private;no_store'])->group(function (): void {
        Route::get('/', [AdministrationDeskController::class, 'index'])->name('index');
        Route::get('audit/export', [AdministrationDeskController::class, 'exportAudit'])->middleware('throttle:20,1,administration')->name('audit.export');
    });
});
