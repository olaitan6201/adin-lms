<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ScheduleClassRequest;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Services\Admin\ClassroomDeskPage;
use App\Services\Learning\ClassSessionWriter;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class ClassroomDeskController
{
    public function index(ClassroomDeskPage $page): Response
    {
        return Inertia::render('Admin/Classroom', [
            ...$page->read(),
            'store' => route('admin.classroom.store', absolute: false),
            'offeringLookup' => route('admin.classroom.offerings', absolute: false),
        ]);
    }

    public function store(
        ScheduleClassRequest $request,
        ClassSessionWriter $writer,
        ?ClassSession $session = null,
    ): RedirectResponse {
        $offering = $session === null
            ? Offering::whereExternalOfferingId($request->offeringId())->firstOrFail()
            : $session->offering()->firstOrFail();

        $writer->save($offering, $request->payload($session), $session);

        return to_route('admin.classroom');
    }
}
