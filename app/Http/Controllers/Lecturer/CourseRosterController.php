<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Models\Offering;
use App\Services\Insights\InsightScope;
use App\Services\Insights\ReportAudience;
use App\Services\Lecturer\WorkspaceRoster;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CourseRosterController extends Controller
{
    public function __construct(
        private readonly InsightScope $scope,
        private readonly WorkspaceRoster $roster,
    ) {}

    public function __invoke(Request $request, Offering $offering): Response
    {
        abort_unless(
            $this->scope->offerings($request->user(), ReportAudience::Lecturer)
                ->where('o.id', $offering->id)
                ->exists(),
            403,
        );

        $offering->loadMissing(['curriculumCourse.course', 'semester.session']);
        $modules = Module::query()->where('offering_id', $offering->id)->count();
        $code = $offering->curriculumCourse?->course?->code ?? $offering->external_offering_id ?? 'Course';
        $term = $offering->semester?->session?->label;

        return Inertia::render('Lecturer/CourseRoster', [
            'title' => $offering->curriculumCourse?->title ?? 'Course title pending',
            'eyebrow' => $term === null ? $code : $code.' · '.$term,
            'roster' => $this->roster->roster($offering, $modules),
            'links' => [
                'workspace' => route('lecturer.courses.show', $offering, false),
            ],
        ]);
    }
}
