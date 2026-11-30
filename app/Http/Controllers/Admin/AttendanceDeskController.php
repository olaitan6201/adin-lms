<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\SaveClassRegisterRequest;
use App\Models\ClassSession;
use App\Services\Admin\AttendanceDeskPage;
use App\Services\Learning\RegisterSaver;
use App\Services\Learning\SessionCodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AttendanceDeskController
{
    public function index(AttendanceDeskPage $page): Response
    {
        return Inertia::render('Admin/Attendance', $page->read());
    }

    public function register(AttendanceDeskPage $page, ClassSession $session, SessionCodes $codes): Response
    {
        $codes->ensure($session);

        return Inertia::render('Admin/Attendance', $page->read($session));
    }

    public function rotateCode(Request $request, ClassSession $session, SessionCodes $codes): RedirectResponse
    {
        $codes->rotate($session, $request->user());

        return to_route('admin.attendance.register', ['session' => $session->id]);
    }

    public function store(
        SaveClassRegisterRequest $request,
        ClassSession $session,
        RegisterSaver $saver,
    ): RedirectResponse {
        $saver->save($session, $request->user(), $request->marks());

        return to_route('admin.attendance');
    }
}
