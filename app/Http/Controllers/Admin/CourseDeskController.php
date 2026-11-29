<?php

namespace App\Http\Controllers\Admin;

use App\Models\Course;
use App\Services\Admin\CourseDeskPage;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CourseDeskController
{
    public function index(Request $request, CourseDeskPage $page): Response
    {
        return Inertia::render('Admin/Course', $page->read($request->user(), $this->selected($request)));
    }

    public function courses(Request $request, ReferenceOptions $options): JsonResponse
    {
        return $this->options($request, fn (string $query): array => $options->courses($query));
    }

    /** @param  callable(string): array<int, array<string, mixed>>  $lookup
     */
    private function options(Request $request, callable $lookup): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $lookup($query)])
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * An unknown course selection reads as no selection so the desk renders its empty state.
     */
    private function selected(Request $request): ?Course
    {
        $request->validate(['course' => ['nullable', 'uuid']]);
        $course = $request->input('course');

        return $course === null ? null : Course::query()->with('department:id,name')->find($course);
    }
}
