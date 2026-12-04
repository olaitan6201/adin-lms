<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\PublishGradebookResultsRequest;
use App\Models\Gradebook;
use App\Services\Admin\GradebookDeskPage;
use App\Services\Assessment\GradebookRelease;
use App\Services\Assessment\PublishGradebookResults;
use App\Services\Lookups\AssessmentOptions;
use App\Services\Lookups\OfferingReference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class GradebookDeskController
{
    public function index(Request $request, GradebookDeskPage $page, GradebookRelease $release): Response
    {
        $book = $this->selected($request);
        $props = $page->read($book);
        $props['release'] = $book === null ? null : $release->panel($book);
        $props['routes']['publish'] = route('admin.gradebook.publish', absolute: false);
        $props['routes']['activate'] = $book === null ? null : route('assessment.activate', ['offering' => $book->offering_id], absolute: false);
        $props['flash'] = $request->session()->get('status');

        return Inertia::render('Admin/Gradebook', $props);
    }

    public function publish(PublishGradebookResultsRequest $request, PublishGradebookResults $publisher): RedirectResponse
    {
        $offering = (string) $request->validated('offering');
        $publisher->run($request->book(), $request->user());

        return to_route('admin.gradebook', ['offering' => $offering])
            ->with('status', 'Results released to the registered learners.');
    }

    public function offerings(Request $request, AssessmentOptions $options): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $options->gradebooks($query)])
            ->header('Cache-Control', 'private, no-store');
    }

    private function selected(Request $request): ?Gradebook
    {
        $offering = OfferingReference::fromRequest($request);

        return $offering === null ? null : Gradebook::query()->where('offering_id', $offering->id)->firstOrFail();
    }
}
