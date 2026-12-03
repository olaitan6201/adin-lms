<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lecturer\ScheduleClassRequest;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Policies\LearningPolicy;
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

    public function index(Request $request, Offering $offering): Response
    {
        abort_unless(app(LearningPolicy::class)->allocated($request->user()->id, $offering), 403);

        return Inertia::render('Lecturer/Classroom', $this->classroom->build($offering));
    }

    public function store(
        ScheduleClassRequest $request,
        Offering $offering,
        ClassroomSchedule $schedule,
        ?ClassSession $session = null,
    ): RedirectResponse {
        abort_unless(app(LearningPolicy::class)->allocated($request->user()->id, $offering), 403);

        if ($request->validated('offering') !== $offering->external_offering_id) {
            throw ValidationException::withMessages([
                'offering' => 'Schedule this class against the offering the page is scoped to.',
            ]);
        }
        if ($session !== null && $session->offering_id !== $offering->id) {
            throw ValidationException::withMessages([
                'offering' => 'A class must remain in its original offering.',
            ]);
        }

        $schedule->save($request, $session);

        return to_route('lecturer.classroom', ['offering' => $offering->id]);
    }
}
