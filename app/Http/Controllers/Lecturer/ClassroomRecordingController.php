<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lecturer\AttachRecordingRequest;
use App\Models\ClassSession;
use App\Services\Learning\ClassroomRecordingAttacher;
use Illuminate\Http\RedirectResponse;

final class ClassroomRecordingController extends Controller
{
    public function store(
        AttachRecordingRequest $request,
        ClassSession $session,
        ClassroomRecordingAttacher $attacher,
    ): RedirectResponse {
        $attacher->attach($request->user(), $session, $request->validated('recordingMaterialId'));

        return to_route('lecturer.classroom');
    }
}
