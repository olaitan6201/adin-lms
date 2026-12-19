<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Requests\Assessment\AnswerSaveRequest;
use App\Http\Resources\Assessment\CandidateQuestionResource;
use App\Models\AttemptQuestion;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Services\Assessment\ExamSession;
use App\Services\Assessment\SebConfig;
use App\Services\Assessment\StartAttempt;
use App\Services\Student\ExamPaperChrome;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ExamSessionController
{
    public function start(Request $request, Examination $exam, StartAttempt $start): RedirectResponse
    {
        try {
            $attempt = $start->run($request->user(), $exam, $request->boolean('fullscreen_confirmed'));
        } catch (HttpException $refused) {
            throw ValidationException::withMessages(['form' => $refused->getMessage()]);
        }

        return to_route('assessment.paper', $attempt);
    }

    public function show(Request $request, ExaminationAttempt $attempt, ExamSession $sessions, ExamPaperChrome $chrome): Response
    {
        $sessions->authorize($request->user(), $attempt);
        if (! $attempt->submitted_at && now()->gte($attempt->expires_at)) {
            $sessions->finish($attempt);
            $attempt->refresh();
        }

        $questions = AttemptQuestion::with(['version:id,prompt,kind,marking_key', 'latestResponse'])
            ->where('attempt_id', $attempt->id)
            ->orderBy('position')
            ->get();
        $policy = $attempt->exam->lockdown();

        return Inertia::render('Assessments/Paper', [
            'attempt' => $attempt->only('id', 'expires_at') + ['state' => $attempt->state->value]
                + $chrome->attempt($attempt, $questions),
            'questions' => $chrome->questions($questions, CandidateQuestionResource::collection($questions)->resolve($request)),
            'title' => $attempt->exam->item->title,
            // The conditions this sitting runs under, as the hall stored them. The candidate's own page reads
            // its rules from here, and the breach tally is deliberately absent: it is the invigilator's. The
            // permitted browser keys and the identity the settings file is sealed to are absent for the same
            // reason neither is a rule the candidate reads — a candidate who holds a key can answer the request
            // hash from any browser and walk past the gate, and a page that names the certificate invites the
            // private key to be asked for beside it.
            'integrity' => array_diff_key($policy, ['seb_keys' => true, 'seb_certificate' => true]),
            // What the camera door needs: whether it is armed at all, the tick the page times itself to, the
            // retention the candidate is told about before the camera runs, and where a frame is posted.
            'snapshot' => [
                'armed' => $policy['record_snapshots'],
                'intervalSeconds' => (int) config('integrity.proctoring.interval_seconds'),
                'retentionDays' => (int) config('integrity.proctoring.retention_days'),
                'uploadUrl' => route('assessment.proctoring.store', $attempt),
            ],
            // The browser this paper may be sat in. The candidate's own page offers the launch link and the
            // plain download; the file is built server-side from the policy above, and the keys a client has
            // to present never travel to it.
            'seb' => [
                'required' => $policy['require_seb'],
                'configUrl' => route('assessment.seb.config', $attempt->exam),
                'launchUrl' => SebConfig::launchUrl(route('assessment.seb.config', $attempt->exam, absolute: true)),
                'helpUrl' => SebConfig::HELP_URL,
            ],
        ]);
    }

    public function save(
        AnswerSaveRequest $request,
        ExaminationAttempt $attempt,
        string $question,
        ExamSession $sessions,
    ): JsonResponse {
        $input = $request->validated();

        $revision = $sessions->save(
            $request->user(),
            $attempt,
            $question,
            (int) $input['revision'],
            $input['answer'],
        );

        return response()->json(['revision' => $revision]);
    }

    public function finish(Request $request, ExaminationAttempt $attempt, ExamSession $sessions): RedirectResponse
    {
        $sessions->finish($attempt, $request->user());

        return to_route('assessment.paper', $attempt);
    }
}
