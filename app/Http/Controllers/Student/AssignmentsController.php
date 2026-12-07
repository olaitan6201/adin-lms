<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\Student\StudentAssignments;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AssignmentsController extends Controller
{
    public function __invoke(Request $request, StudentAssignments $assignments): Response
    {
        return Inertia::render('Student/Assignments', [
            'assignments' => $assignments->build($request->user()),
        ]);
    }
}
