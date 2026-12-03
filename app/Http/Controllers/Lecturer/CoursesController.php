<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Services\Lecturer\LecturerCourses;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CoursesController extends Controller
{
    public function __invoke(Request $request, LecturerCourses $courses): Response
    {
        return Inertia::render('Lecturer/Courses', [
            'courses' => $courses->build($request->user()),
            'flash' => $request->session()->get('status'),
        ]);
    }
}
