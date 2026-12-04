<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lecturer\ImportGradebookSheetRequest;
use App\Http\Requests\Lecturer\ReleaseGradebookRequest;
use App\Models\Gradebook;
use App\Models\Offering;
use App\Policies\LearningPolicy;
use App\Services\Assessment\PublishGradebookResults;
use App\Services\Lecturer\LecturerGradebook;
use App\Services\Lecturer\LecturerScoreSheetImport;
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
            'workspace' => null,
            'flash' => $request->session()->get('status'),
        ]);
    }

    public function show(Request $request, Offering $offering, LecturerGradebook $gradebook): Response
    {
        $this->authoriseAllocation($request, $offering);

        return Inertia::render('Lecturer/Gradebook', [
            ...$gradebook->build($request->user(), $offering),
            'workspace' => route('lecturer.courses.show', $offering, false),
            'flash' => $request->session()->get('status'),
        ]);
    }

    public function import(
        ImportGradebookSheetRequest $request,
        Offering $offering,
        LecturerScoreSheetImport $importer,
    ): RedirectResponse {
        $this->authoriseAllocation($request, $offering);
        $count = $importer->run($request->sheetFile(), $offering, $request->user());
        $marks = $count === 1 ? 'mark' : 'marks';
        $message = $count === 0
            ? 'The score sheet had no new marks to import.'
            : "Imported {$count} {$marks} from the score sheet.";

        return to_route('lecturer.gradebook.show', ['offering' => $offering->id])->with('status', $message);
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
