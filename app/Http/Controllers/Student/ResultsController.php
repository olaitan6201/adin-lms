<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\Student\StudentResults;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ResultsController extends Controller
{
    public function __invoke(Request $request, StudentResults $results): Response
    {
        return Inertia::render('Student/Results', [
            'results' => $results->build($request->user()),
        ]);
    }
}
