<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ScheduleClassRequest;
use App\Models\ClassSession;
use App\Services\Admin\ClassroomDeskPage;
use App\Services\Learning\ClassroomSchedule;
use App\Services\Lookups\OfferingReference;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ClassroomDeskController
{
    public function index(Request $request, ClassroomDeskPage $page): Response
    {
        $offering = OfferingReference::fromRequest($request);

        return Inertia::render('Admin/Classroom', [
            ...$page->read($request->user(), $offering),
            'store' => route(
                'admin.classroom.store',
                $offering === null ? [] : ['offering' => $offering->id],
                absolute: false,
            ),
            'offeringLookup' => route('admin.classroom.offerings', absolute: false),
        ]);
    }

    public function store(
        ScheduleClassRequest $request,
        ClassroomSchedule $schedule,
        ?ClassSession $session = null,
    ): RedirectResponse {
        $saved = $schedule->save($request, $session);
        $scope = $request->query('offering');

        return to_route(
            'admin.classroom',
            is_string($scope) && $scope === $saved->offering_id ? ['offering' => $scope] : [],
        );
    }
}
