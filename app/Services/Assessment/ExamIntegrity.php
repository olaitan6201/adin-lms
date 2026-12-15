<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\IntegrityEvent;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * What the examination hall allows, what it recorded, and what a breach costs.
 *
 * The sitting's conditions are fixed the moment a candidate starts, so the ledger of what happened against
 * them is the only account that matters. Both halves of that account are therefore written here, inside one
 * locked row: the recorded event and the server's own tally of it. A candidate's browser reports what it
 * observed and nothing else — it never chooses the count, the threshold or the consequence, because a client
 * that can be opened in a devtools panel can be edited.
 */
final class ExamIntegrity
{
    /** One kind of breach is recorded once per window: a tab flicked back and forth is one offence, not nine. */
    private const COALESCE_SECONDS = 10;

    /** Distinct receipts one attempt may hold, so a stuck client cannot grow its own row without bound. */
    private const RECEIPT_LIMIT = 1000;

    /** Recorded events per attempt and kind, bounding the ledger a hostile page can write. */
    private const EVENT_LIMIT = 100;

    /**
     * Set the conditions for a sitting that no candidate has started.
     *
     * Unsent switches keep whatever the row already holds, so a desk that still posts one checkbox cannot
     * silently disarm the rest. Once any attempt exists the policy is immutable: a candidate who accepted
     * these rules must be judged by them for the whole of their paper.
     *
     * @param  array<string, mixed>  $changes
     */
    public function configure(Examination $exam, User $actor, array $changes): void
    {
        DB::transaction(function () use ($exam, $actor, $changes) {
            $exam = Examination::lockForUpdate()->findOrFail($exam->id);
            abort_if(ExaminationAttempt::where('exam_id', $exam->id)->exists(), 409, 'Candidates have already started.');
            $policy = Examination::readLockdown(array_merge($exam->security_policy ?? [], $changes));
            $exam->forceFill(['security_policy' => $policy])->save();
            $this->event(IntegrityEvent::PolicySet, $actor, $exam, null, $policy);
        });
    }

    /**
     * The canonical form of a policy, used as the thing a candidate is shown and then asked to accept.
     *
     * @param  array<string, mixed>  $policy
     */
    public static function fingerprint(array $policy): string
    {
        return hash('sha256', json_encode(Examination::readLockdown($policy), JSON_THROW_ON_ERROR));
    }

    /**
     * Note that this candidate has read the conditions this sitting runs under.
     *
     * Idempotent while the conditions hold: re-reading the rules is not news, and the hall must not fill the
     * ledger with a row per double-click. A changed policy changes the fingerprint, which makes the next
     * acknowledgement a real one.
     */
    public function acknowledge(Examination $exam, User $actor): void
    {
        $policy = $exam->lockdown();

        if ($this->accepted($exam, $actor, $policy) !== null) {
            return;
        }

        $this->event(IntegrityEvent::Acknowledged, $actor, $exam, null, ['policy' => self::fingerprint($policy)]);
    }

    /**
     * When this actor last accepted exactly these conditions, or null when they never did.
     *
     * Read from the ledger rather than from a flag on the request, so a start that skips the rules page is
     * refused by the same record an invigilator would cite.
     *
     * @param  array<string, mixed>|null  $policy
     */
    public function accepted(Examination $exam, User $actor, ?array $policy = null): ?DateTimeInterface
    {
        $wanted = $policy === null ? null : self::fingerprint($policy);
        $rows = AuditLog::query()
            ->where('subject_key', AuditLog::subject($exam))
            ->where('action', IntegrityEvent::Acknowledged->value)
            ->where('actor_id', $actor->id)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get(['occurred_at', 'details']);

        foreach ($rows as $row) {
            if ($wanted === null || ($row->details['policy'] ?? null) === $wanted) {
                return $row->occurred_at;
            }
        }

        return null;
    }

    /**
     * Whether these conditions carry a rule the candidate has to accept before their clock starts.
     *
     * A passive paper that only keeps a visibility note has nothing to accept: it states no penalty, and the
     * disclosure of what it records belongs to the paper itself. A threshold, a lockdown switch, a camera the
     * hall will feed, a browser the candidate has to install and a promise to submit on a breach all change
     * what sitting the paper costs, so the hall asks first.
     */
    public function demandsAcceptance(Examination $exam): bool
    {
        $policy = $exam->lockdown();

        return $policy['max_violations'] > 0
            || $policy['require_fullscreen']
            || $policy['block_tab_switching']
            || $policy['prevent_copy']
            || $policy['prevent_print']
            || $policy['block_devtools']
            || $policy['record_snapshots']
            || $policy['require_seb']
            || $policy['auto_submit_on_breach'];
    }

    /**
     * Take one observation from a candidate's paper: record it, count it, and end the attempt if it ran out.
     *
     * @param  IntegrityEvent  $event  What the page observed; the platform's own kinds only.
     */
    public function signal(
        ExaminationAttempt $attempt,
        User $actor,
        ExamSession $sessions,
        ?string $observation,
        IntegrityEvent $event = IntegrityEvent::PageHidden,
    ): void {
        DB::transaction(function () use ($attempt, $actor, $sessions, $observation, $event) {
            $attempt = ExaminationAttempt::lockForUpdate()->findOrFail($attempt->id);
            $sessions->authorize($actor, $attempt);
            $policy = $attempt->exam->lockdown();
            abort_unless($this->reported($event, $policy), 403);
            abort_if($attempt->submitted_at || now()->gte($attempt->expires_at), 409);

            if ($observation !== null && ! $this->unseen($attempt, $observation)) {
                return;
            }

            $recorded = AuditLog::where('attempt_id', $attempt->id)->where('action', $event);

            if ((clone $recorded)->where('occurred_at', '>', now()->subSeconds(self::COALESCE_SECONDS))->exists() || $recorded->count() >= self::EVENT_LIMIT) {
                return;
            }

            $this->event($event, $actor, $attempt->exam, $attempt->id);

            if ($this->violates($event, $policy)) {
                $this->strike($attempt, $actor, $sessions, $policy, $event);
            }
        }, 3);
    }

    /**
     * Note what an invigilator made of one recorded observation.
     *
     * Any kind the hall reports can be annotated, not only the visibility note it started with, and a review
     * is written once: two verdicts on the same signal would leave the ledger without an answer to give.
     */
    public function review(Examination $exam, AuditLog $signal, User $actor, string $note): void
    {
        DB::transaction(function () use ($exam, $signal, $actor, $note) {
            $signal = AuditLog::where('subject_key', AuditLog::subject($exam))->whereIn('action', IntegrityEvent::reportable())
                ->lockForUpdate()->findOrFail($signal->id);
            abort_if(AuditLog::where('subject_key', AuditLog::entry($signal->id))->where('action', IntegrityEvent::Reviewed)->exists(), 409);
            $this->event(IntegrityEvent::Reviewed, $actor, $signal, $signal->attempt_id, ['note' => $note]);
        });
    }

    /**
     * Charge the attempt one breach and close it if the accepted rules said the hall would.
     *
     * The tally moves in the same locked transaction as the event it comes from: nothing counts twice, and no
     * window leaves a recorded offence the count has not seen.
     *
     * @param  array<string, mixed>  $policy
     */
    private function strike(ExaminationAttempt $attempt, User $actor, ExamSession $sessions, array $policy, IntegrityEvent $event): void
    {
        $attempt->forceFill(['violation_count' => $attempt->violation_count + 1])->save();
        $limit = $policy['max_violations'];

        if ($limit < 1 || ! $policy['auto_submit_on_breach'] || $attempt->violation_count < $limit) {
            return;
        }

        $attempt->forceFill(['flagged_at' => now()])->save();
        $sessions->finish($attempt, $actor);
        $this->event(IntegrityEvent::AutoSubmitted, $actor, $attempt->exam, $attempt->id, [
            'violations' => $attempt->violation_count,
            'limit' => $limit,
            'through' => $event->value,
        ]);
    }

    /**
     * Keep a receipt only the first time it arrives, so a retry of a lost response cannot count twice.
     *
     * Coalesced observations are remembered too: their 204 must not invite a later resend.
     */
    private function unseen(ExaminationAttempt $attempt, string $observation): bool
    {
        $receipts = $attempt->visibility_receipts ?? [];

        if (in_array(strtolower($observation), $receipts, true)) {
            return false;
        }

        abort_if(count($receipts) >= self::RECEIPT_LIMIT, 409, 'Visibility receipt limit reached.');
        $receipts[] = strtolower($observation);
        $attempt->forceFill(['visibility_receipts' => $receipts])->save();

        return true;
    }

    /** Whether these conditions let a page report this event at all: an unmonitored kind is refused. */
    private function reported(IntegrityEvent $event, array $policy): bool
    {
        return match ($event) {
            IntegrityEvent::PageHidden => $policy['observe_visibility'] || $policy['block_tab_switching'],
            IntegrityEvent::FullscreenExit => $policy['require_fullscreen'],
            IntegrityEvent::WindowBlur => $policy['block_tab_switching'],
            IntegrityEvent::CopyAttempt => $policy['prevent_copy'],
            IntegrityEvent::PrintAttempt => $policy['prevent_print'],
            IntegrityEvent::DevToolsOpen => $policy['block_devtools'],
            default => false,
        };
    }

    /**
     * Whether one recorded event of this kind breaks the rules the candidate accepted.
     *
     * A lost window focus is recorded and never charged: a notification banner is not misconduct, and the
     * switch that matters raises a visibility event of its own. The desk reads the same rule the tally does,
     * so a note listed as a breach always moved the count.
     *
     * @param  array<string, mixed>  $policy
     */
    public function violates(IntegrityEvent $event, array $policy): bool
    {
        return match ($event) {
            IntegrityEvent::PageHidden => $policy['block_tab_switching'],
            IntegrityEvent::FullscreenExit => $policy['require_fullscreen'],
            IntegrityEvent::CopyAttempt => $policy['prevent_copy'],
            IntegrityEvent::PrintAttempt => $policy['prevent_print'],
            IntegrityEvent::DevToolsOpen => $policy['block_devtools'],
            default => false,
        };
    }

    /**
     * Write one entry on this sitting's integrity ledger.
     *
     * Public because the gate in front of a paper has a debt of its own to record, and a refusal the desk
     * never sees is a refusal that did not happen as far as the examination is concerned.
     */
    public function event(IntegrityEvent $event, User $actor, Model $subject, ?string $attempt, array $details = []): void
    {
        AuditLog::forceCreate([
            'action' => $event->value,
            'actor_id' => $actor->id,
            'subject_key' => AuditLog::subject($subject),
            'attempt_id' => $attempt,
            'occurred_at' => now(),
            'details' => $details,
        ]);
    }
}
