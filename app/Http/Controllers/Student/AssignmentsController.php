<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\Assessment\PeerReviewReader;
use App\Services\Student\StudentAssignments;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AssignmentsController extends Controller
{
    public function __invoke(Request $request, StudentAssignments $assignments, PeerReviewReader $reviews): Response
    {
        return Inertia::render('Student/Assignments', [
            'assignments' => $assignments->build($request->user()),
            // Peer review is a separate read because it is a different promise: the register answers for the
            // learner's own work, and this answers for somebody else's.
            'reviews' => $reviews->for($request->user()),
        ]);
    }
}
