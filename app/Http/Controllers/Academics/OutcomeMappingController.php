<?php

namespace App\Http\Controllers\Academics;

use App\Http\Controllers\Controller;
use App\Http\Requests\OutcomeMappingRequest;
use App\Models\Curriculum;
use App\Models\OutcomeMapping;
use App\Services\Academics\OutcomeMappingEditing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The quality lead's coverage map: which programme outcome each course outcome serves.
 *
 * {@see OutcomeMappingEditing} owns the three refusals — an approved version, a pair from different versions and
 * a pair that is already mapped — and the trail each write leaves.
 */
class OutcomeMappingController extends Controller
{
    public function store(
        OutcomeMappingRequest $request,
        Curriculum $version,
        OutcomeMappingEditing $editing,
    ): RedirectResponse {
        $recorded = $editing->link($version, $request->validated(), $request->user());

        return back()->with('success', $recorded === null
            ? 'That outcome pair was already mapped.'
            : 'Course outcome mapped to the programme outcome.');
    }

    public function update(
        OutcomeMappingRequest $request,
        Curriculum $version,
        OutcomeMapping $mapping,
        OutcomeMappingEditing $editing,
    ): RedirectResponse {
        $editing->repoint($version, $mapping, $request->validated(), $request->user());

        return back()->with('success', 'Outcome mapping updated.');
    }

    public function destroy(
        Request $request,
        Curriculum $version,
        OutcomeMapping $mapping,
        OutcomeMappingEditing $editing,
    ): RedirectResponse {
        $editing->unlink($version, $mapping, $request->user());

        return back()->with('success', 'Outcome mapping removed.');
    }
}
