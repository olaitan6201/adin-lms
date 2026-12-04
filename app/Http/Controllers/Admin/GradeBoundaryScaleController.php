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
 * page carries the current band rows for reading and the raw minimums for the editor.
 */
final class GradeBoundaryScaleController
{
    public function page(GradeBoundaryScale $scale, GradeBandDisplay $display): Response
    {
        $boundaries = $scale->current();

        return Inertia::render('Admin/GradeBoundaries', [
            'boundaries' => $boundaries,
            'bands' => $display->rows($boundaries),
            'endpoint' => route('admin.grade-boundaries', absolute: false),
            'receipt' => session('grade_scale_receipt'),
        ]);
    }

    public function save(GradeBoundaryScaleRequest $request, GradeBoundaryScale $scale): RedirectResponse
    {
        $scale->save($request->user(), $request->boundaries());

        return to_route('admin.grade-boundaries')->with('grade_scale_receipt', 'Grade boundaries saved.');
    }
}
