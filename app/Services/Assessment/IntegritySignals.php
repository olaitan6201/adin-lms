<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\IntegrityEvent;
use App\Models\AuditLog;
use App\Models\ExaminationAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * One observation arriving from a candidate's paper: whether it may be told, whether it is new, and what it costs.
 *
 * A candidate's browser reports what it observed and nothing else — it never chooses the count, the threshold or
 * the consequence, because a client that can be opened in a devtools panel can be edited. Everything this class
 * writes therefore happens inside one locked attempt row, in the same transaction as the tally it moves: a page
 * cannot be made to count twice for one departure, nor to grow its own ledger without bound.
 */
final class IntegritySignals
{
    /** One kind of breach is recorded once per window: a tab flicked back and forth is one offence, not nine. */
    private const COALESCE_SECONDS = 10;

    /** Distinct receipts one attempt may hold, so a stuck client cannot grow its own row without bound. */
    private const RECEIPT_LIMIT = 1000;

    /** Recorded events per attempt and kind, bounding the ledger a hostile page can write. */
    private const EVENT_LIMIT = 100;

    public function __construct(private readonly ExamIntegrity $integrity) {}

    /**
     * Take one observation from a candidate's paper: record it, count it, and end the attempt if it ran out.
     *
     * @param  IntegrityEvent  $event  What the page observed; the platform's own kinds only.
     */
    public function receive(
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
            abort_unless(self::reported($event, $policy), 403);
            abort_if($attempt->submitted_at || now()->gte($attempt->expires_at), 409);

            if ($observation !== null && ! $this->unseen($attempt, $observation)) {
                return;
            }

            $recorded = AuditLog::where('attempt_id', $attempt->id)->where('action', $event);

            if ((clone $recorded)->where('occurred_at', '>', now()->subSeconds(self::COALESCE_SECONDS))->exists() || $recorded->count() >= self::EVENT_LIMIT) {
                return;
            }

            $this->integrity->event($event, $actor, $attempt->exam, $attempt->id);

            if ($this->integrity->violates($event, $policy)) {
                $this->strike($attempt, $actor, $sessions, $policy, $event);
            }
        }, 3);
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
        $this->integrity->event(IntegrityEvent::AutoSubmitted, $actor, $attempt->exam, $attempt->id, [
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
    private static function reported(IntegrityEvent $event, array $policy): bool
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
}
