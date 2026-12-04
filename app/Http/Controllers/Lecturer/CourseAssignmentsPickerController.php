<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The direct entry for the lecturer assignment desk: the rail opens the desk here, and a lecturer who
 * reaches it without a course chooses the allocated offering to open.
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
