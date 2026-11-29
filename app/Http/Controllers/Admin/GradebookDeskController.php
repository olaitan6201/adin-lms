<?php

namespace App\Http\Controllers\Admin;

use App\Models\Gradebook;
use App\Services\Admin\GradebookDeskPage;
use App\Services\Lookups\AssessmentOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class GradebookDeskController
{
    public function index(Request $request, GradebookDeskPage $page): Response
    {
        return Inertia::render('Admin/Gradebook', $page->read($this->selected($request)));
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
        $request->validate(['offering' => ['nullable', 'uuid', 'exists:offerings,id']]);
        $offering = $request->input('offering');

        return $offering === null ? null : Gradebook::where('offering_id', $offering)->firstOrFail();
    }
}
