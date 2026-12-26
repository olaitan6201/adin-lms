<?php

namespace App\Http\Controllers\Academics;

use App\Http\Controllers\Controller;
use App\Http\Requests\OutcomeStatementRequest;
use App\Models\CourseOutcome;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\ProgrammeOutcome;
use App\Services\Academics\OutcomeStatementEditing;
use Illuminate\Http\RedirectResponse;

/**
 * The curriculum editor's outcome statements, which are the definition a version carries rather than a judgement
 * about it. {@see OutcomeStatementEditing} owns the refusals — a version that has left Draft, a course or outcome
 * of another version — and the trail each write leaves.
 */
class OutcomeStatementController extends Controller
{
    public function storeProgramme(
        OutcomeStatementRequest $request,
        Curriculum $version,
        OutcomeStatementEditing $editing,
    ): RedirectResponse {
        $editing->addProgramme($version, $request->validated(), $request->user());

        return back()->with('success', 'Programme outcome added.');
    }

    public function updateProgramme(
        OutcomeStatementRequest $request,
        Curriculum $version,
        ProgrammeOutcome $outcome,
        OutcomeStatementEditing $editing,
    ): RedirectResponse {
        $editing->reviseProgramme($version, $outcome, $request->validated(), $request->user());

        return back()->with('success', 'Programme outcome updated.');
    }

    public function storeCourse(
        OutcomeStatementRequest $request,
        Curriculum $version,
        CurriculumCourse $entry,
        OutcomeStatementEditing $editing,
    ): RedirectResponse {
        $editing->addCourse($version, $entry, $request->validated(), $request->user());

        return back()->with('success', 'Course outcome added.');
    }

    public function updateCourse(
        OutcomeStatementRequest $request,
        Curriculum $version,
        CourseOutcome $outcome,
        OutcomeStatementEditing $editing,
    ): RedirectResponse {
        $editing->reviseCourse($version, $outcome, $request->validated(), $request->user());

        return back()->with('success', 'Course outcome updated.');
    }
}
