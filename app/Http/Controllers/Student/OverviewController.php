<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\Student\StudentOverview;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class OverviewController extends Controller
{
    public function __invoke(Request $request, StudentOverview $overview): Response
    {
        return Inertia::render('Student/Overview', [
            'overview' => $overview->build($request->user()),
        ]);
    }
}
