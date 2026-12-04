<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assessment\DirectScoreRequest;
use App\Http\Requests\Lecturer\ImportGradebookSheetRequest;
use App\Http\Requests\Lecturer\ReleaseGradebookRequest;
use App\Models\AssessmentItem;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Models\Offering;
use App\Policies\LearningPolicy;
use App\Services\Assessment\PublishGradebookResults;
use App\Services\Assessment\ScoreLedger;
use App\Services\Lecturer\LecturerGradebook;
use App\Services\Lecturer\LecturerGradebookSave;
use App\Services\Lecturer\LecturerScoreSheetImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class GradebookController extends Controller
{
    public function show(Request $request, Offering $offering, LecturerGradebook $gradebook): Response
    {
        $this->authoriseAllocation($request, $offering);

        return Inertia::render('Lecturer/Gradebook', [
            ...$gradebook->build($request->user(), $offering),
            'workspace' => route('lecturer.courses.show', $offering, false),
            'flash' => $request->session()->get('status'),
        ]);
    }

    public function score(
        DirectScoreRequest $request,
        Offering $offering,
        AssessmentItem $item,
        ScoreLedger $scores,
    ): RedirectResponse {
        $this->authoriseAllocation($request, $offering);
        $book = $item->gradebook;
        abort_if($book === null || $book->offering_id !== $offering->id, 404);
        abort_unless($item->kind->acceptsDirectScores(), 422);
        Gate::authorize('mark', $item);

        $data = $request->validated();
        abort_if(
            Grade::query()
                ->where('policy_id', $book->policy_id)
                ->where('enrolment_id', $data['enrolment'])
                ->exists(),
            409,
            'This learner\'s result is already in moderation, approved or published, so the score sheet no longer accepts changes.',
        );

        DB::transaction(fn () => $scores->append(
            $item,
            $data['enrolment'],
            (string) $data['points'],
            $data['reason'],
            $request->user()->id,
        ));

        return back();
    }

    public function save(Request $request, Offering $offering, LecturerGradebookSave $saver): RedirectResponse
    {
        $this->authoriseAllocation($request, $offering);
        $count = $saver->run($offering, $request->user());
        $message = $count === 0
            ? 'The score sheet had no complete entries to save.'
            : 'Saved the score sheet. '.$count.' '.($count === 1 ? 'result is' : 'results are').' now in moderation.';

        return to_route('lecturer.gradebook.show', ['offering' => $offering->id])->with('status', $message);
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
