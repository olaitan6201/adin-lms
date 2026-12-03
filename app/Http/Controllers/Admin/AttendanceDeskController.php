<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\SaveClassRegisterRequest;
use App\Models\ClassSession;
use App\Services\Admin\AttendanceDeskPage;
use App\Services\Learning\RegisterSaver;
use App\Services\Learning\SessionCodes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AttendanceDeskController
{
    public function register(AttendanceDeskPage $page, ClassSession $session): Response
    {
        return Inertia::render('Admin/Attendance', $page->read($session));
    }

    public function data(AttendanceDeskPage $page, ClassSession $session): JsonResponse
    {
        return response()
            ->json($page->registerData($session))
            ->header('Cache-Control', 'private, no-store');
    }

    public function rotateCode(Request $request, ClassSession $session, SessionCodes $codes): RedirectResponse
    {
        $codes->rotate($session, $request->user());

        return $this->afterRegister($request, $session);
    }

    public function store(
        SaveClassRegisterRequest $request,
        ClassSession $session,
        RegisterSaver $saver,
    ): RedirectResponse {
        $saver->save($session, $request->user(), $request->marks());

        return $this->afterRegister($request, $session);
    }

    /**
     * The register is also served to officers who cannot open the classroom, so the redirect
     * follows the desk the actor can actually reach instead of answering 403 after a save.
     */
    private function afterRegister(Request $request, ClassSession $session): RedirectResponse
    {
        if ($request->user()->can('manage-delivery-links')) {
            return to_route('admin.classroom', ['offering' => $session->offering_id]);
        }

        return to_route('admin.attendance.register', ['session' => $session->id]);
    }
}
