<?php

namespace App\Http\Controllers\Admin;

use App\Models\Course;
use App\Services\Admin\CourseDeskPage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CourseDeskController
{
    public function index(Request $request, Course $course, CourseDeskPage $page): Response
    {
        return Inertia::render('Admin/Course', [
            ...$page->read($request->user(), $course),
            'topbarTitle' => 'Course overview',
        ]);
    }
}
