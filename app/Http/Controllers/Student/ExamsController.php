<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\Student\StudentExams;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ExamsController extends Controller
{
    public function __invoke(Request $request, StudentExams $exams): Response
    {
        return Inertia::render('Student/Exams', [
            'exams' => $exams->build($request->user()),
        ]);
    }
}
