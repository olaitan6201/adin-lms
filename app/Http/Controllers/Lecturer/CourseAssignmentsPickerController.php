<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The self-open entry for the lecturer assignment desk: the rail has no assignment entry, so a lecturer
 * who reaches the desk without a course chooses the allocated offering to open.
 */
final class CourseAssignmentsPickerController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Lecturer/CourseAssignmentsPicker', [
            'lookup' => route('lecturer.classroom.offerings', [], false),
            'template' => route('lecturer.courses.assignments.index', ['offering' => 'OFFERING'], false),
        ]);
    }
}
