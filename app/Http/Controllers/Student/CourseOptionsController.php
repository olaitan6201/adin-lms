<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\Student\StudentCourseOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The course list behind the register's checklist switcher. It answers with the learner's own registered
 * courses only; the register revalidates the chosen reference when it builds the checklist.
 */
final class CourseOptionsController extends Controller
{
    public function __invoke(Request $request, StudentCourseOptions $options): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);

        return response()
            ->json(['options' => $options->query($request->user(), (string) $request->input('q', ''))])
            ->header('Cache-Control', 'private, no-store');
    }
}
