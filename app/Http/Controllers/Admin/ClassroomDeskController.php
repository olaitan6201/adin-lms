<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ScheduleClassRequest;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Services\Admin\ClassroomDeskPage;
use App\Services\Learning\ClassroomSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ClassroomDeskController
{
    public function index(Request $request, Offering $offering, ClassroomDeskPage $page): Response
    {
        return Inertia::render('Admin/Classroom', [
            ...$page->read($request->user(), $offering),
            'store' => route('admin.classroom.store', ['offering' => $offering->id], absolute: false),
            'offeringLookup' => route('admin.classroom.offerings', absolute: false),
        ]);
    }

    public function store(
        ScheduleClassRequest $request,
        Offering $offering,
        ClassroomSchedule $schedule,
        ?ClassSession $session = null,
    ): RedirectResponse {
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

        return to_route('admin.classroom', ['offering' => $offering->id]);
    }
}
