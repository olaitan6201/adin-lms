<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\Student\StudentCourses;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CoursesController extends Controller
{
    public function __invoke(Request $request, StudentCourses $courses): Response
    {
        $course = $request->query('course');

        return Inertia::render('Student/Courses', [
            'courses' => $courses->build($request->user(), is_string($course) ? $course : null),
        ]);
    }
}
