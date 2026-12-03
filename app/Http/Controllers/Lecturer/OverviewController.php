<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Services\Lecturer\LecturerOverview;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class OverviewController extends Controller
{
    public function __invoke(Request $request, LecturerOverview $overview): Response
    {
        return Inertia::render('Lecturer/Overview', [
            'overview' => $overview->build($request->user()),
        ]);
    }
}
