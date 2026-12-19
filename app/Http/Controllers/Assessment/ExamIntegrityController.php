<?php

namespace App\Http\Controllers\Assessment;

use App\Enums\Assessment\IntegrityEvent;
use App\Http\Requests\Assessment\ExamIntegrityRequest;
use App\Http\Requests\Assessment\VisibilitySignalRequest;
use App\Models\AttemptObservation;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Services\Assessment\ExamIntegrity;
use App\Services\Assessment\ExamSession;
use App\Services\Assessment\StartAttempt;
use Illuminate\Database\Eloquent\Builder;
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
    /** Frames listed per candidate on the desk: a strip to read, not the whole retention. */
    private const SNAPSHOT_ROWS = 12;

    public function show(Request $request, Examination $exam, ExamIntegrity $integrity): Page
    {
        Gate::authorize('mark', $exam->item);
        $flagged = $request->boolean('flagged');
        $policy = $exam->lockdown();
        $signals = AuditLog::where('subject_key', AuditLog::subject($exam))->whereIn('action', IntegrityEvent::reportable())
            ->when($flagged, fn ($query) => $query->whereIn('attempt_id', $this->flaggedAttempts($exam)))
            ->with(['attempt.enrolment.student:id,matric_number'])->orderByDesc('id')->simplePaginate(30);
        $reviews = AuditLog::whereIn('subject_key', $signals->pluck('id')->map(fn (string $id): string => AuditLog::entry($id)))
            ->where('action', IntegrityEvent::Reviewed)
            ->with('actor:id,full_name')->get()->keyBy('subject_key');

        return Inertia::render('Assessments/Integrity', [
            'exam' => $exam->id,
            'title' => $exam->item->title,
            'policy' => $policy,
            // What the desk may act on: whether the sitting is SEB-only, the browser builds it permits, the identity
            // its file is sealed to, and where to download the settings it hands those builds. The keys are sent in
            // full because the panel writes the whole list on every save — a count would let an untouched box paste
            // back as empty and revoke every key the sitting has. The certificate travels for the same reason: a
            // field seeded with nothing would clear the seal on an unrelated save. Both are public material about a
            // client, not a rule a candidate reads, so this is the staff door and a candidate never sees either.
            'seb' => [
                'required' => $policy['require_seb'],
                'keys' => $policy['seb_keys'],
                'certificate' => $policy['seb_certificate'],
                'configUrl' => route('assessment.integrity.seb.config', $exam),
            ],
            'locked' => ExaminationAttempt::where('exam_id', $exam->id)->exists(),
            'flagged' => $flagged,
            'candidates' => $this->candidates($exam, $flagged),
            'signals' => $signals->through(function ($signal) use ($integrity, $policy, $reviews): array {
                $event = IntegrityEvent::tryFrom($signal->action);
                $review = $reviews->get(AuditLog::entry($signal->id));

                return [
                    'id' => $signal->id,
                    'learner' => $signal->attempt->enrolment->student->matric_number,
                    'ordinal' => $signal->attempt->ordinal,
                    'at' => $signal->occurred_at,
                    'event' => $event?->label() ?? 'Hall observation',
                    'charge' => $event !== null && $integrity->violates($event, $policy),
                    'note' => $review?->details['note'] ?? null,
                    'reviewer' => $review?->actor?->full_name,
                ];
            }),
        ]);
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

    public function signal(VisibilitySignalRequest $request, ExaminationAttempt $attempt, ExamIntegrity $integrity, ExamSession $sessions): HttpResponse
    {
        $integrity->signal($attempt, $request->user(), $sessions, $request->validated('observation_id'), $request->event());

        return response()->noContent();
    }

    public function review(Request $request, Examination $exam, AuditLog $signal, ExamIntegrity $integrity): RedirectResponse
    {
        Gate::authorize('mark', $exam->item);
        $data = $request->validate(['note' => 'required|string|max:1500']);
        $integrity->review($exam, $signal, $request->user(), $data['note']);

        return back();
    }

    /**
     * Each attempt against this sitting, with the hall's own tally and the reason it ended one.
     *
     * @return list<array<string, mixed>>
     */
    private function candidates(Examination $exam, bool $flagged): array
    {
        $attempts = ExaminationAttempt::query()
            ->where('exam_id', $exam->id)
            ->when($flagged, fn ($query) => $query->whereNotNull('flagged_at'))
            ->with('enrolment.student:id,matric_number')
            ->orderByDesc('violation_count')
            ->orderBy('id')
            ->limit(100)
            ->get();
        $ended = AuditLog::whereIn('attempt_id', $attempts->pluck('id'))
            ->where('action', IntegrityEvent::AutoSubmitted->value)
            ->orderByDesc('occurred_at')
            ->get(['attempt_id', 'details', 'occurred_at'])
            ->keyBy('attempt_id');
        $frames = $this->frames($attempts->pluck('id')->all());

        return $attempts->map(function (ExaminationAttempt $attempt) use ($ended, $frames): array {
            $breach = $ended->get($attempt->id);
            $through = IntegrityEvent::tryFrom((string) ($breach?->details['through'] ?? ''));

            return [
                'attempt' => $attempt->id,
                'learner' => $attempt->enrolment?->student?->matric_number ?? 'Candidate '.$attempt->ordinal,
                'ordinal' => $attempt->ordinal,
                'state' => $attempt->state->value,
                'violations' => $attempt->violation_count,
                'flagged' => $attempt->flagged_at !== null,
                'accepted' => $attempt->acknowledged_at !== null,
                'snapshots' => $frames[$attempt->id] ?? [],
                'ended' => $breach === null ? null : [
                    'at' => $breach->occurred_at,
                    'through' => $through?->label() ?? 'Hall breach',
                    'limit' => (int) ($breach->details['limit'] ?? 0),
                ],
            ];
        })->all();
    }

    /**
     * The frames each attempt holds, newest first and no more than a strip's worth per candidate.
     *
     * Only rows are read here; the bytes stay behind the observation door until the desk opens one, and a
     * reader reaches this list only through the same `mark` gate that door asks for.
     *
     * @param  list<string>  $attemptIds
     * @return array<string, list<array<string, mixed>>>
     */
    private function frames(array $attemptIds): array
    {
        if ($attemptIds === []) {
            return [];
        }

        return AttemptObservation::query()
            ->whereIn('examination_attempt_id', $attemptIds)
            ->orderByDesc('captured_at')
            ->orderByDesc('id')
            ->get(['id', 'examination_attempt_id', 'captured_at', 'bytes'])
            ->groupBy('examination_attempt_id')
            ->map(fn ($rows): array => $rows->take(self::SNAPSHOT_ROWS)->map(fn (AttemptObservation $frame): array => [
                'id' => $frame->id,
                'at' => $frame->captured_at,
                'url' => route('assessment.integrity.observation', $frame),
                'bytes' => $frame->bytes,
            ])->values()->all())
            ->all();
    }

    /** @return Builder<ExaminationAttempt> */
    private function flaggedAttempts(Examination $exam): Builder
    {
        return ExaminationAttempt::query()->where('exam_id', $exam->id)->whereNotNull('flagged_at')->select('id');
    }
}
