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
    public function index(): Response
    {
        return $this->page(null);
    }

    public function show(Request $request, Offering $offering, LecturerAttendance $attendance): Response
    {
        abort_unless(app(LearningPolicy::class)->allocated($request->user()->id, $offering), 403);

        return $this->page($attendance->build($offering));
    }

    /**
     * The rail picker supplies the offering uuid, so the page always carries the lookup it needs
     * to open the desk the same way from the self-open landing.
     *
     * @param  array<string, mixed>|null  $desk
     */
    private function page(?array $desk): Response
    {
        return Inertia::render('Lecturer/Attendance', [
            'desk' => $desk,
            'lookup' => route('lecturer.attendance.offerings', absolute: false),
            'template' => str_replace(
                '__ID__',
                '{offering}',
                route('lecturer.attendance.show', ['offering' => '__ID__'], absolute: false),
            ),
        ]);
    }
}
