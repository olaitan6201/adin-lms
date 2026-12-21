<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Enums\Assessment\AttemptState;
use App\Enums\OfferingStatus;
use App\Models\Accommodation;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\Offering;
use App\Models\User;
use App\Policies\AssessmentItemPolicy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StartAttempt
{
    public function __construct(
        private AssessmentItemPolicy $access,
        private ExamPaper $paper,
        private ScoreLedger $ledger,
        private ExamIntegrity $integrity,
    ) {}

    /**
     * Note that this learner has read the conditions this sitting runs under.
     *
     * Written through the same learner door as {@see self::run()}, so a candidate can only accept the rules of
     * a paper they are actually allowed to sit. Accepting again under unchanged conditions adds nothing to the
     * ledger; a changed policy has to be accepted again, because it is a different set of rules.
     */
    public function acknowledge(User $user, Examination $exam): void
    {
        DB::transaction(function () use ($user, $exam) {
            $exam = Examination::lockForUpdate()->findOrFail($exam->id);
            $this->access->learner($user, $exam->item->gradebook->offering_id)->lockForUpdate()->firstOrFail();
            $this->integrity->acknowledge($exam, $user);
        }, 3);
    }

    /**
     * Open the next attempt at this sitting, or hand back the one already in flight.
     *
     * `$fullscreenConfirmed` is what the hall's own press reports: the browser took full screen on a real
     * gesture and then asked for the paper. A page cannot prove its state to a server, so the attestation is
     * not evidence, it is the candidate's answer to the condition they accepted — and the server still refuses
     * a sitting that asks for full screen when the press did not carry it, so the switch is a door rather than
     * a caption. A sitting that never asked opens on any press.
     */
    public function run(User $user, Examination $exam, bool $fullscreenConfirmed = false): ExaminationAttempt
    {
        return DB::transaction(function () use ($exam, $user, $fullscreenConfirmed) {
            if (DB::getDriverName() === 'sqlite') {
                // SQLite ignores FOR UPDATE. Reserve its writer before opening a read snapshot.
                Examination::whereKey($exam->id)->update(['max_attempts' => DB::raw('max_attempts')]);
            }

            $exam = Examination::lockForUpdate()->findOrFail($exam->id);
            $learner = $this->access->learner($user, $exam->item->gradebook->offering_id)
                ->lockForUpdate()
                ->firstOrFail();
            $rules = Accommodation::where('exam_id', $exam->id)
                ->where('enrolment_id', $learner->id)
                ->first()?->overrides ?? [];
            $closes = Carbon::parse($rules['closes_at'] ?? $exam->closes_at);
            $attempts = ExaminationAttempt::where('exam_id', $exam->id)->where('enrolment_id', $learner->id);
            $last = $attempts->latest('ordinal')->lockForUpdate()->first();
            if ($last && ! $last->submitted_at) {
                return $last;
            }

            Offering::whereKey($exam->item->gradebook->offering_id)
                ->where('status', OfferingStatus::Published)->lockForUpdate()->firstOrFail();

            abort_unless(
                now()->gte(Carbon::parse($rules['opens_at'] ?? $exam->opens_at)) && now()->lt($closes),
                422,
                'Exam is closed.',
            );
            $accepted = $this->integrity->accepted($exam, $user, $exam->lockdown());
            abort_if($this->integrity->demandsAcceptance($exam) && $accepted === null, 422, 'Read and accept the examination rules before you start.');
            // Rules first: a candidate who has not read them has a step to take before the window matters.
            abort_unless(! $exam->lockdown()['require_fullscreen'] || $fullscreenConfirmed, 422, 'This paper is sat full screen. Enter full screen, then start it from there.');
            $next = 1 + ($last->ordinal ?? 0);
            abort_if($next > ($rules['max_attempts'] ?? $exam->max_attempts), 409, 'Attempt limit reached.');
            $attempt = ExaminationAttempt::forceCreate([
                'exam_id' => $exam->id,
                'enrolment_id' => $learner->id,
                'ordinal' => $next,
                'started_at' => now(),
                'expires_at' => now()->addSeconds($rules['duration_seconds'] ?? $exam->duration_seconds)->min($closes),
                'acknowledged_at' => $accepted,
                'state' => AttemptState::Active,
            ]);
            $this->paper->generate($attempt);
            $this->ledger->audit(AssessmentEvent::ExamStarted, $attempt, $user->id, [], $attempt->id);

            return $attempt;
        }, 3);
    }
}
