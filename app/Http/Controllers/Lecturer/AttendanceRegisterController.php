<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lecturer\SaveClassRegisterRequest;
use App\Models\ClassSession;
use App\Models\User;
use App\Policies\LearningPolicy;
use App\Services\Admin\AttendanceDeskPage;
use App\Services\Learning\RegisterSaver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The Attendance desk's register: the drawer reads and saves the class register without
 * leaving the desk.
 */
final class AttendanceRegisterController extends Controller
{
    public function data(Request $request, ClassSession $session, AttendanceDeskPage $page): JsonResponse
    {
        $this->authoriseAllocation($request->user(), $session);
        $store = route('lecturer.attendance.register.store', ['session' => $session->id], absolute: false);

        return response()
            ->json($page->registerData($session, $store))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(
        SaveClassRegisterRequest $request,
        ClassSession $session,
        RegisterSaver $saver,
    ): JsonResponse|RedirectResponse {
        $saver->save($session, $request->user(), $request->marks());

        return $this->afterSave($request, $session, ['saved' => true]);
    }

    /** @param  array<string, mixed>  $payload */
    private function afterSave(Request $request, ClassSession $session, array $payload): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json($payload)->header('Cache-Control', 'private, no-store');
        }

        return to_route('lecturer.attendance.show', ['offering' => $session->offering_id]);
    }

    private function authoriseAllocation(User $user, ClassSession $session): void
    {
        abort_unless(app(LearningPolicy::class)->allocated($user->id, $session->offering()->firstOrFail()), 403);
    }
}
