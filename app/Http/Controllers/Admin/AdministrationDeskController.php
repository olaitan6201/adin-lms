<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\AdministrationDeskPage;
use App\Services\Admin\AuditTrailRows;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Institutional governance desk. The tabs read the stores the platform already
 * writes to; every change still goes through the existing operations and
 * security endpoints, which enforce their own permissions.
 */
final class AdministrationDeskController
{
    public function index(Request $request, AdministrationDeskPage $page): InertiaResponse
    {
        return Inertia::render('Admin/Administration', $page->read($request->user()));
    }

    public function exportAudit(AuditTrailRows $audit): Response
    {
        return response($audit->csv(), 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="audit-log-'.now()->format('Ymd-His').'.csv"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
