<?php

namespace App\Http\Controllers\Learning;

use App\Services\Learning\StudentDownloads;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class StudentDownloadsController
{
    public function __invoke(Request $request, StudentDownloads $downloads): Response
    {
        $student = $request->user()->student;
        abort_unless($student, 403);
        $materials = $downloads->forStudent($student);

        // The counts are read off the authorised rows so the list and the KPI can never disagree.
        return Inertia::render('Learning/Downloads', [
            'materials' => $materials,
            'summary' => [
                'fileCount' => $materials->count(),
                'courseCount' => $materials->pluck('courseCode')->unique()->count(),
            ],
        ]);
    }
}
