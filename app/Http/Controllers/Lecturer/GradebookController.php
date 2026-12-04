<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lecturer\ReleaseGradebookRequest;
use App\Models\Gradebook;
use App\Models\Offering;
use App\Policies\LearningPolicy;
use App\Services\Assessment\PublishGradebookResults;
use App\Services\Lecturer\LecturerGradebook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class GradebookController extends Controller
{
    public function index(Request $request, LecturerGradebook $gradebook): Response
    {
        return Inertia::render('Lecturer/Gradebook', [
            ...$gradebook->build($request->user(), null),
            'flash' => $request->session()->get('status'),
        ]);
    }

    public function show(Request $request, Offering $offering, LecturerGradebook $gradebook): Response
    {
        $this->authoriseAllocation($request, $offering);

        return Inertia::render('Lecturer/Gradebook', [
            ...$gradebook->build($request->user(), $offering),
            'flash' => $request->session()->get('status'),
        ]);
    }

    public function publish(
        ReleaseGradebookRequest $request,
        Offering $offering,
        PublishGradebookResults $publisher,
    ): RedirectResponse {
        $this->authoriseAllocation($request, $offering);
        $book = Gradebook::query()->where('offering_id', $offering->id)->firstOrFail();
        $publisher->run($book, $request->user());

        return to_route('lecturer.gradebook.show', ['offering' => $offering->id]);
    }

    private function authoriseAllocation(Request $request, Offering $offering): void
    {
        abort_unless(app(LearningPolicy::class)->allocated((string) $request->user()->id, $offering), 403);
    }
}
