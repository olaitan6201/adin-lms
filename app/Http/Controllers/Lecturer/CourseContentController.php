<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ContentAccessRequest;
use App\Http\Requests\Learning\LessonRequest;
use App\Http\Requests\Learning\RevisionRequest;
use App\Models\LearningMaterial;
use App\Models\MaterialVersion;
use App\Models\Module;
use App\Models\Offering;
use App\Models\User;
use App\Policies\LearningPolicy;
use App\Services\Admin\ContentDeskWrites;
use App\Services\Admin\ContentLessonRows;
use App\Services\Admin\ContentResourceRows;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Content authoring inside an offering the lecturer is allocated to. The lesson and revision
 * requests already require a teaching allocation; this controller adds the offering scope check
 * around the shared content writers and keeps every link on lecturer routes.
 */
final class CourseContentController extends Controller
{
    /** The content writers stay shared; only the links the editor receives are lecturer routes. */
    private const LESSON_ROUTES = [
        'update' => 'lecturer.courses.lessons.save',
        'materials' => 'lecturer.courses.materials.store',
    ];

    public function lesson(
        Request $request,
        Offering $offering,
        Module $lesson,
        ContentLessonRows $rows,
    ): JsonResponse {
        $this->authorise($request->user(), $offering);
        abort_unless($lesson->offering_id === $offering->id, 404);

        $row = collect($rows->rows($offering, self::LESSON_ROUTES))->firstWhere('id', $lesson->id);
        abort_if($row === null, 404);

        return $this->json($row);
    }

    public function saveLesson(
        LessonRequest $request,
        Offering $offering,
        ContentDeskWrites $writes,
        ?Module $lesson = null,
    ): RedirectResponse {
        $writes->saveLesson($request, $offering, $lesson);

        return $this->workspace($offering, 'content');
    }

    public function storeMaterial(
        RevisionRequest $request,
        Offering $offering,
        Module $lesson,
        ContentDeskWrites $writes,
        ?LearningMaterial $material = null,
    ): RedirectResponse {
        $writes->saveMaterial($request, $offering, $lesson, $material);

        return $this->workspace($offering, 'resources');
    }

    public function restoreMaterial(
        Request $request,
        Offering $offering,
        Module $lesson,
        LearningMaterial $material,
        MaterialVersion $version,
        ContentDeskWrites $writes,
    ): RedirectResponse {
        $this->authorise($request->user(), $offering);
        $writes->restoreRevision($offering, $lesson, $material, $version, $request->user());

        return $this->workspace($offering, 'resources');
    }

    public function updateAccess(
        ContentAccessRequest $request,
        Offering $offering,
        LearningMaterial $material,
        ContentDeskWrites $writes,
    ): RedirectResponse {
        abort_unless($material->module()->where('offering_id', $offering->id)->exists(), 404);
        $writes->saveAccess($request, $material);

        return $this->workspace($offering, 'resources');
    }

    public function resource(
        Request $request,
        Offering $offering,
        LearningMaterial $material,
        ContentResourceRows $rows,
    ): JsonResponse {
        $this->authorise($request->user(), $offering);
        abort_unless($material->module()->where('offering_id', $offering->id)->exists(), 404);

        return $this->json($rows->detail($material, [
            'download' => 'learning.download',
            'update' => 'lecturer.courses.materials.access',
            'revision' => 'lecturer.courses.materials.store',
            'restore' => 'lecturer.courses.materials.restore',
        ]));
    }

    private function authorise(User $user, Offering $offering): void
    {
        abort_unless(app(LearningPolicy::class)->allocated($user->id, $offering), 403);
    }

    private function workspace(Offering $offering, string $tab): RedirectResponse
    {
        return redirect()->route('lecturer.courses.show', ['offering' => $offering->id, 'tab' => $tab]);
    }

    /** @param  array<string, mixed>  $payload */
    private function json(array $payload): JsonResponse
    {
        return response()->json($payload)->header('Cache-Control', 'private, no-store');
    }
}
