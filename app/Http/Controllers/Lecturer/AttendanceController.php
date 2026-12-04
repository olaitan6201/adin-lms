<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Models\Offering;
use App\Policies\LearningPolicy;
use App\Services\Lecturer\LecturerAttendance;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AttendanceController extends Controller
{
    public function show(Request $request, Offering $offering, LecturerAttendance $attendance): Response
    {
        abort_unless(app(LearningPolicy::class)->allocated($request->user()->id, $offering), 403);

        return Inertia::render('Lecturer/Attendance', [
            'desk' => $attendance->build($offering),
            'workspace' => route('lecturer.courses.show', $offering, false),
        ]);
    }
}
