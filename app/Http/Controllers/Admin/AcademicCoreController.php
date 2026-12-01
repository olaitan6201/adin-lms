<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\AcademicCoreRequest;
use App\Http\Resources\Admin\AcademicCoreResource;
use App\Services\Academics\AcademicCoreCatalogueExport;
use App\Services\Academics\AcademicCorePage;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

    public function programmes(Request $request, ReferenceOptions $options): JsonResponse
    {
        return $this->reference($request, fn (string $query): array => $options->curriculumProgrammes($query));
    }

    public function specialisations(Request $request, ReferenceOptions $options): JsonResponse
    {
        return $this->reference($request, fn (string $query): array => $options->curriculumSpecialisations($query));
    }

    /** @param  callable(string): array<int, array<string, mixed>>  $lookup */
    private function reference(Request $request, callable $lookup): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $lookup($query)])
            ->header('Cache-Control', 'private, no-store');
    }
}
