<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ContentAccessRequest;
use App\Http\Requests\Admin\ContentLessonRequest;
use App\Http\Requests\Admin\ContentResourceRequest;
use App\Models\LearningMaterial;
use App\Models\MaterialVersion;
use App\Models\Module;
use App\Models\Offering;
use App\Services\Admin\ContentDeskPage;
use App\Services\Admin\ContentDeskWrites;
use App\Services\Admin\ContentResourceRows;
use App\Services\Learning\PrivateUpload;
use App\Services\Lookups\ContentOptions;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin content library desk. Reads come from ContentDeskPage, writes are delegated to
 * ContentDeskWrites and every reference is revalidated on the server.
 */
final class ContentDeskController
{
    public function index(Request $request, ContentDeskPage $page): Response
    {
        return Inertia::render('Admin/Content', $page->read($this->selected($request)));
    }

    public function offerings(Request $request, ReferenceOptions $options): JsonResponse
    {
        return $this->options($request, fn (string $query): array => $options->offerings($query));
    }

    public function lessons(Request $request, Offering $offering, ContentOptions $options): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $options->lessons($offering, $query)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function resource(LearningMaterial $material, ContentResourceRows $rows): JsonResponse
    {
        return response()->json($rows->detail($material))
            ->header('Cache-Control', 'private, no-store');
    }

    public function download(Offering $offering, MaterialVersion $version): StreamedResponse
    {
        $material = $version->material;
        abort_unless($material?->module?->offering_id === $offering->id, 404);
        $file = $version->file;
        abort_unless(
            $file !== null
                && $file->validation_status === PrivateUpload::VALIDATED
                && str_starts_with($file->object_key, PrivateUpload::DIRECTORY.'/'),
            404,
        );

        return Storage::disk('academic')->download($file->object_key, $file->filename, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function saveLesson(
        ContentLessonRequest $request,
        Offering $offering,
        ContentDeskWrites $writes,
        ?Module $lesson = null,
    ): RedirectResponse {
        $writes->saveLesson($request, $offering, $lesson);

        return to_route('admin.content', ['offering' => $offering->external_offering_id]);
    }

    public function storeMaterial(
        ContentResourceRequest $request,
        Offering $offering,
        Module $lesson,
        ContentDeskWrites $writes,
        ?LearningMaterial $material = null,
    ): RedirectResponse {
        $writes->saveMaterial($request, $offering, $lesson, $material);

        return to_route('admin.content', ['offering' => $offering->external_offering_id]);
    }

    public function updateAccess(
        ContentAccessRequest $request,
        Offering $offering,
        LearningMaterial $material,
        ContentDeskWrites $writes,
    ): RedirectResponse {
        abort_unless($material->module()->value('offering_id') === $offering->id, 404);
        $writes->saveAccess($request, $material);

        return to_route('admin.content', ['offering' => $offering->external_offering_id]);
    }

    /** The operator picks from the shared offering lookup; the server revalidates the reference. */
    private function selected(Request $request): ?Offering
    {
        $request->validate(['offering' => ['nullable', 'string', 'max:191']]);
        $external = trim((string) $request->input('offering', ''));

        if ($external === '') {
            return null;
        }

        return Offering::query()->where('external_offering_id', $external)->firstOrFail();
    }

    /** @param  callable(string): list<array<string, mixed>>  $lookup
     */
    private function options(Request $request, callable $lookup): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $lookup($query)])
            ->header('Cache-Control', 'private, no-store');
    }
}
