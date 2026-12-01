<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\AcademicCoreRequest;
use App\Http\Resources\Admin\AcademicCoreResource;
use App\Services\Academics\AcademicCoreCatalogueExport;
use App\Services\Academics\AcademicCorePage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AcademicCoreController
{
    public function index(AcademicCoreRequest $request, AcademicCorePage $page): Response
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
            ))->resolve($request),
        );
    }

    public function export(AcademicCoreCatalogueExport $export): StreamedResponse
    {
        return $export->download();
    }
}
