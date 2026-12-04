<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\GradeBoundaryScaleRequest;
use App\Services\Assessment\GradeBoundaryScale;
use App\Services\Lecturer\GradeBandDisplay;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Serves and saves the institution grade boundaries every new gradebook activation applies. The
 * page carries the active version's band rows for reading and the raw minimums for the editor.
 */
final class GradeBoundaryScaleController
{
    public function page(GradeBoundaryScale $scale, GradeBandDisplay $display): Response
    {
        $snapshot = $scale->snapshot();

        return Inertia::render('Admin/GradeBoundaries', [
            'boundaries' => $snapshot['boundaries'],
            'bands' => $display->rows($snapshot['boundaries']),
            'version' => $snapshot['version'],
            'endpoint' => route('admin.grade-boundaries', absolute: false),
            'receipt' => session('grade_scale_receipt'),
        ]);
    }

    public function save(GradeBoundaryScaleRequest $request, GradeBoundaryScale $scale): RedirectResponse
    {
        $version = $scale->save($request->user(), $request->boundaries());

        return to_route('admin.grade-boundaries')
            ->with('grade_scale_receipt', 'Grade boundaries saved as version '.$version->version.'.');
    }
}
