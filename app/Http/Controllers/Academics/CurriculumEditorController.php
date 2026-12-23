<?php

namespace App\Http\Controllers\Academics;

use App\Http\Controllers\Controller;
use App\Http\Requests\CurriculumEntryRequest;
use App\Http\Requests\CurriculumPrerequisiteRequest;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Services\Academics\CurriculumDraftEditing;
use Illuminate\Http\RedirectResponse;

/**
 * The curriculum editor's writes, all of which are refused unless the gate admits the actor and the version is
 * still theirs to change. {@see CurriculumDraftEditing} owns the two refusals and the trail each write leaves.
 */
class CurriculumEditorController extends Controller
{
    public function store(
        CurriculumEntryRequest $request,
        Curriculum $version,
        CurriculumDraftEditing $editing,
    ): RedirectResponse {
        $editing->assign($version, $request->validated(), $request->user());

        return back()->with('success', 'Course assigned to the draft version.');
    }

    public function update(
        CurriculumEntryRequest $request,
        Curriculum $version,
        CurriculumCourse $entry,
        CurriculumDraftEditing $editing,
    ): RedirectResponse {
        $editing->revise($version, $entry, $request->validated(), $request->user());

        return back()->with('success', 'Curriculum entry updated.');
    }

    public function prerequisite(
        CurriculumPrerequisiteRequest $request,
        Curriculum $version,
        CurriculumCourse $entry,
        CurriculumDraftEditing $editing,
    ): RedirectResponse {
        $recorded = $editing->require($version, $entry, $request->validated('required_entry_id'), $request->user());

        return back()->with('success', $recorded
            ? 'Prerequisite recorded.'
            : 'That prerequisite was already recorded.');
    }
}
