<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Models\Offering;
use App\Services\Insights\InsightScope;
use App\Services\Insights\ReportAudience;
use App\Services\Lecturer\CourseWorkspace;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CourseWorkspaceController extends Controller
{
    private const TABS = ['overview', 'content', 'resources', 'assignments', 'gradebook', 'attendance', 'discussions'];

    public function __construct(
        private readonly InsightScope $scope,
        private readonly CourseWorkspace $workspace,
    ) {}

    public function __invoke(Request $request, Offering $offering): Response
    {
        abort_unless(
            $this->scope->offerings($request->user(), ReportAudience::Lecturer)
                ->where('o.id', $offering->id)
                ->exists(),
            403,
        );

        return Inertia::render('Lecturer/CourseWorkspace', [
            'workspace' => $this->workspace->build($offering),
            'tab' => in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : null,
        ]);
    }
}
