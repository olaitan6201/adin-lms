<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Models\Assignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records an assignment's peer review plan, and nothing else. The assignment setup write is shared with the
 * submission rules, so the review plan is written through its own door: a lecturer changing how work is reviewed
 * cannot disturb the hand-in window a learner is already submitting against, and the trail says who set it.
 */
final class ConfigurePeerReview
{
    public function __construct(private ScoreLedger $ledger) {}

    public function run(Assignment $assignment, array $data, User $actor): void
    {
        DB::transaction(function () use ($actor, $assignment, $data): void {
            $locked = Assignment::lockForUpdate()->findOrFail($assignment->id);
            $plan = PeerReviewSettings::write($data, (string) config('app.timezone'));
            $this->assertWindow($plan, $locked);
            $before = PeerReviewSettings::wire($locked->peerReview(), $locked);
            $locked->forceFill(['peer_review' => $plan === [] ? null : $plan])->save();
            $this->ledger->audit(AssessmentEvent::PeerReviewConfigured, $locked, $actor->id, [
                'before' => $before,
                'after' => PeerReviewSettings::wire($locked->peerReview(), $locked),
            ]);
        });
    }

    /**
     * A review window that closes before the work is due would book reviewers against submissions that do not
     * exist yet, and one that closes before it opens can never be acted on. Both are refused rather than stored
     * as a plan the desk would later have to explain away.
     *
     * @param  array<string, mixed>  $plan
     */
    private function assertWindow(array $plan, Assignment $assignment): void
    {
        if ($plan === []) {
            return;
        }

        $window = PeerReviewSettings::read($plan);
        $opens = $window['opens_at'];
        $closes = $window['closes_at'];

        if ($opens !== null && $closes !== null && $closes->lt($opens)) {
            throw ValidationException::withMessages([
                'peer_review_closes_at' => 'The review window cannot close before it opens.',
            ]);
        }

        if ($closes !== null && $closes->lt($assignment->due_at)) {
            throw ValidationException::withMessages([
                'peer_review_closes_at' => 'The review window cannot close before the assignment is due.',
            ]);
        }
    }
}
