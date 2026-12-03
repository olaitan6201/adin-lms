<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ScheduleClassRequest;
use App\Models\ClassSession;
use App\Services\Admin\ClassroomDeskPage;
use App\Services\Learning\ClassroomSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ClassroomDeskController
{
    public function index(Request $request, ClassroomDeskPage $page): Response
    {
        return Inertia::render('Admin/Classroom', [
            ...$page->read($request->user()),
            'store' => route('admin.classroom.store', absolute: false),
            'offeringLookup' => route('admin.classroom.offerings', absolute: false),
        ]);
    }

    public function store(
        ScheduleClassRequest $request,
        ClassroomSchedule $schedule,
        ?ClassSession $session = null,
    ): RedirectResponse {
        $schedule->save($request, $session);

        return to_route('admin.classroom');
    }
}
