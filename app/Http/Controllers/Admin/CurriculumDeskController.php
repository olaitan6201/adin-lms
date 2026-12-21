<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\AcademicCoreRequest;
use App\Http\Resources\Admin\AcademicCoreResource;
use App\Services\Academics\AcademicCorePage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The curriculum desk is the screen itself: course definitions, programme versions and the
 * outcome mapping QA reports against. The academic-core URL serves the same register, so no
 * route in the admin rail lands on a redirect.
 */
final class CurriculumDeskController
{
    public function __invoke(AcademicCoreRequest $request, AcademicCorePage $page): Response
    {
        return Inertia::render(
            'Admin/AcademicCore',
            AcademicCoreResource::make($page->read(
                $request->user(),
                $request->validated('course'),
                (int) ($request->validated('course_page') ?? 1),
                [
                    'q' => $request->validated('q'),
                    'level' => $request->validated('level'),
                    'semester' => $request->validated('semester'),
                    'requirement' => $request->validated('requirement'),
                ],
                $request->validated('version'),
                $request->validated('revision'),
            ))->resolve($request),
        );
    }
}
