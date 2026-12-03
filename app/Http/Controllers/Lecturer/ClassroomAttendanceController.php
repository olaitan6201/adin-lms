<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lecturer\SaveClassRegisterRequest;
use App\Models\ClassSession;
use App\Models\User;
use App\Policies\LearningPolicy;
use App\Services\Admin\AttendanceDeskPage;
use App\Services\Learning\RegisterSaver;
use App\Services\Learning\SessionCodes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class ClassroomAttendanceController extends Controller
{
    public function data(Request $request, ClassSession $session, AttendanceDeskPage $page): JsonResponse
    {
        $this->authoriseAllocation($request->user(), $session);
        $store = route('lecturer.classroom.register.store', ['session' => $session->id], absolute: false);
        $code = route('lecturer.classroom.register.code', ['session' => $session->id], absolute: false);

        return response()
            ->json($page->registerData($session, $store, $code))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(
        SaveClassRegisterRequest $request,
        ClassSession $session,
        RegisterSaver $saver,
    ): RedirectResponse {
        $saver->save($session, $request->user(), $request->marks());

        return to_route('lecturer.classroom', ['offering' => $session->offering_id]);
    }

    public function code(Request $request, ClassSession $session, SessionCodes $codes): RedirectResponse
    {
        $this->authoriseAllocation($request->user(), $session);
        $codes->rotate($session, $request->user());

        return to_route('lecturer.classroom', ['offering' => $session->offering_id]);
    }

    private function authoriseAllocation(User $user, ClassSession $session): void
    {
        abort_unless(app(LearningPolicy::class)->allocated($user->id, $session->offering()->firstOrFail()), 403);
    }
}
