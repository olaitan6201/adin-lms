<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\GradeBoundaryScaleRequest;
use App\Models\EntryCohort;
use App\Services\Assessment\GradeBoundaryScale;
use App\Services\Lecturer\GradeBandDisplay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Serves and saves the A–F grade boundaries each admission set is graded on. The page carries the
 * selected set's bands for reading and the raw minimums for the editor; a set without a saved scale
 * starts from the preset, because its gradebooks cannot be set until one is stored.
 */
final class GradeBoundaryScaleController
{
    public function page(Request $request, GradeBoundaryScale $scale, GradeBandDisplay $display): Response
    {
        $sets = EntryCohort::query()->orderBy('code')->get(['id', 'code', 'label']);
        $selected = $sets->firstWhere('id', (string) $request->query('set')) ?? $sets->first();
        $snapshot = $selected === null ? ['version' => null, 'boundaries' => []] : $scale->snapshot($selected);
        $draft = $selected === null ? ['version' => null, 'boundaries' => []] : $scale->draft($selected);

        return Inertia::render('Admin/GradeBoundaries', [
            'sets' => $sets->map(fn (EntryCohort $set): array => [
                'id' => $set->id,
                'code' => $set->code,
                'label' => $set->label,
            ])->all(),
            'selected' => $selected?->id,
            'boundaries' => $draft['boundaries'],
            'bands' => $display->rows($draft['boundaries']),
            'version' => $snapshot['version'],
            'endpoint' => route('admin.grade-boundaries', absolute: false),
            'receipt' => session('grade_scale_receipt'),
        ]);
    }

    public function save(GradeBoundaryScaleRequest $request, GradeBoundaryScale $scale): RedirectResponse
    {
        $set = $request->set();
        $version = $scale->save($request->user(), $set, $request->boundaries());

        return to_route('admin.grade-boundaries', ['set' => $set->id])
            ->with('grade_scale_receipt', 'Grade boundaries for '.$set->label.' saved as version '.$version->version.'.');
    }
}
