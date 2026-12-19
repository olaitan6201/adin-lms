<?php

namespace Database\Seeders;

use App\Enums\Assessment\PeerInfluence;
use App\Models\Assignment;
use Carbon\CarbonImmutable;

/**
 * The peer review an assignment has once its lecturer has paired the handed-in work.
 *
 * The plan goes into the column `PeerReviewSettings::write` owns, and the reviews a live round would have produced
 * come from DemoPeerReviewBookings, which follows the rule `AssignPeerReviews` applies. The round is dated with the
 * last hand-in it took, so any script that arrived afterwards is honestly unbooked and the desk counts it as work
 * with no reviewer yet.
 */
final class DemoPeerReviews
{
    /** How long after the pairing the review window shuts, so the seeded round is still live on screen. */
    private const WINDOW_DAYS = 6;

    public function pair(Assignment $assignment): void
    {
        $bookings = app(DemoPeerReviewBookings::class);
        $scripts = $bookings->scripts($assignment);

        if ($scripts->isEmpty()) {
            return;
        }

        $pairing = $bookings->opening($assignment, $scripts);

        $this->plan($assignment, $pairing);
        $bookings->record($assignment, $scripts, $pairing);
    }

    /**
     * The plan as the settings desk stores it: a window that opened with the pairing and shuts a week later, and an
     * advisory influence, which is the answer that keeps a peer figure off the mark ledger.
     */
    private function plan(Assignment $assignment, CarbonImmutable $pairing): void
    {
        $assignment->forceFill([
            'peer_review' => [
                'enabled' => true,
                'reviewers_per_submission' => DemoPeerReviewBookings::READERS,
                'blind' => true,
                'opens_at' => $pairing->format('Y-m-d H:i:s'),
                'closes_at' => $pairing->addDays(self::WINDOW_DAYS)->format('Y-m-d H:i:s'),
                'influence' => PeerInfluence::Advisory->value,
                'weight' => 0,
            ],
        ])->save();
    }
}
