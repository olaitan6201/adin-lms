<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\AttachClassroomRecordingRequest;
use App\Models\LearningMaterial;
use App\Models\Offering;
use App\Services\Learning\ClassroomRecordings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class ClassroomRecordingController
{
    public function index(Request $request, Offering $offering, ClassroomRecordings $recordings): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);

        return response()->json([
            'options' => $recordings->options($request->user(), $offering, trim((string) $request->input('q', ''))),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(
        AttachClassroomRecordingRequest $request,
        LearningMaterial $material,
        ClassroomRecordings $recordings,
    ): RedirectResponse {
        $recordings->attach($request->user(), $material, $request->validated('moduleId'), $request->validated('name'));

        return back();
    }
}
