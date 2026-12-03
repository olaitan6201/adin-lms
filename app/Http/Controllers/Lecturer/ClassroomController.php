<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lecturer\ScheduleClassRequest;
use App\Models\ClassSession;
use App\Services\Learning\ClassroomSchedule;
use App\Services\Lecturer\LecturerClassroom;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ClassroomController extends Controller
{
    public function __construct(private readonly LecturerClassroom $classroom) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Lecturer/Classroom', $this->classroom->build($request->user()));
    }

    public function store(
        ScheduleClassRequest $request,
        ClassroomSchedule $schedule,
        ?ClassSession $session = null,
    ): RedirectResponse {
        if ($session !== null && $session->offering->external_offering_id !== $request->validated('offering')) {
            throw ValidationException::withMessages([
                'offering' => 'A class must remain in its original offering.',
            ]);
        }

        $schedule->save($request, $session);

        return to_route('lecturer.classroom');
    }
}
