<?php

namespace App\Http\Controllers\Academics;

use App\Enums\CurriculumDecision;
use App\Enums\CurriculumStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CurriculumDecisionRequest;
use App\Models\CourseRevision;
use App\Models\Curriculum;
use App\Services\Academics\CurriculumApproval;
use Illuminate\Http\RedirectResponse;

class CurriculumDecisionController extends Controller
{
    public function curriculum(CurriculumDecisionRequest $request, Curriculum $version, string $action, CurriculumApproval $approval): RedirectResponse
    {
        $approval->change($version, CurriculumDecision::from($action), CurriculumStatus::from($request->validated('status')), $request->user());

        return back()->with('success', 'Curriculum decision recorded.');
    }

    public function revision(CurriculumDecisionRequest $request, CourseRevision $revision, string $action, CurriculumApproval $approval): RedirectResponse
    {
        $approval->change($revision, CurriculumDecision::from($action), CurriculumStatus::from($request->validated('status')), $request->user());

        return back()->with('success', 'Course revision decision recorded.');
    }
}
