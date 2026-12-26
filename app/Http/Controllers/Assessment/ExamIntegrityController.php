<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Requests\Assessment\ExamIntegrityRequest;
use App\Http\Requests\Assessment\VisibilitySignalRequest;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Services\Assessment\ExamIntegrity;
use App\Services\Assessment\ExamIntegrityDesk;
use App\Services\Assessment\ExamSession;
use App\Services\Assessment\IntegritySignals;
use App\Services\Assessment\StartAttempt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as Page;

/**
 * The examination hall's own page: the conditions a sitting runs under, what its candidates did against
 * them, and what the hall did in return.
 *
 * The conditions are the lecturers' to set and the candidates' to accept, never the page's to decide. The
 * breach tally is read from the attempt row the server incremented, so a candidate cannot argue a count the
 * browser kept. Marks are not touched here — an ended paper is graded by its marker like any other.
 */
class ExamIntegrityController
{
    public function show(Request $request, Examination $exam, ExamIntegrityDesk $desk): Page
    {
        Gate::authorize('mark', $exam->item);

        return Inertia::render('Assessments/Integrity', $desk->read($exam, $request->boolean('flagged')));
    }

    public function configure(ExamIntegrityRequest $request, Examination $exam, ExamIntegrity $integrity): RedirectResponse
    {
        Gate::authorize('mark', $exam->item);
        $integrity->configure($exam, $request->user(), $request->policy());

        return back();
    }

    /**
     * Record that this candidate accepted the conditions the sitting runs under, before their clock starts.
     *
     * The learner door is `StartAttempt`'s own: only someone this sitting is open to can accept its rules, so
     * a stranger cannot fill the ledger with an acceptance that would unlock a paper for them.
     */
    public function acknowledge(Examination $exam, Request $request, StartAttempt $start): HttpResponse
    {
        $start->acknowledge($request->user(), $exam);

        return response()->noContent();
    }

    public function signal(VisibilitySignalRequest $request, ExaminationAttempt $attempt, IntegritySignals $signals, ExamSession $sessions): HttpResponse
    {
        $signals->receive($attempt, $request->user(), $sessions, $request->validated('observation_id'), $request->event());

        return response()->noContent();
    }

    public function review(Request $request, Examination $exam, AuditLog $signal, ExamIntegrity $integrity): RedirectResponse
    {
        Gate::authorize('mark', $exam->item);
        $data = $request->validate(['note' => 'required|string|max:1500']);
        $integrity->review($exam, $signal, $request->user(), $data['note']);

        return back();
    }
}
