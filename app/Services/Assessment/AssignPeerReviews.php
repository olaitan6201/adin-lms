<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Enums\Assessment\PeerReviewState;
use App\Models\Assignment;
use App\Models\SubmissionReview;
use App\Models\SubmissionVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Books reviewers onto the work that has been handed in.
 *
 * Who may be booked, in which order they are reached and who is refused as a party to the script comes from
 * PeerReviewPool. Decided here is the booking itself: one run fills only the gaps a version still has, so
 * running it again never duplicates a booking and never disturbs a review already written.
 */
final class AssignPeerReviews
{
    public function __construct(private ScoreLedger $ledger) {}

    /**
     * @return array{booked: int, short: list<string>} `short` names the submissions that could not be filled
     */
    public function run(Assignment $assignment, User $actor): array
    {
        return DB::transaction(function () use ($actor, $assignment): array {
            $plan = PeerReviewSettings::plan($assignment);
            $locked = Assignment::lockForUpdate()->findOrFail($assignment->id);
            $pool = PeerReviewPool::candidates($locked);
            $booked = 0;
            $short = [];

            foreach ($this->work($locked) as $version) {
                $filled = $this->fill($locked, $version, $pool, $plan['reviewers']);

                $booked += $filled['booked'];

                if ($filled['short']) {
                    $short[] = $version->id;
                }
            }

            $this->expire($locked, $plan);
            $this->ledger->audit(AssessmentEvent::PeerReviewAssigned, $locked, $actor->id, [
                'booked' => $booked,
                'short' => count($short),
                'reviewers' => $plan['reviewers'],
            ]);

            return ['booked' => $booked, 'short' => $short];
        });
    }

    /**
     * One row per handed-in script: the newest revision of each submission, because a reviewer is booked against
     * the work the learner last stood behind, ordered by submission so the pairing is the same whichever order
     * the queries returned in.
     *
     * @return list<SubmissionVersion>
     */
    private function work(Assignment $assignment): array
    {
        return SubmissionVersion::newestPerSubmission($assignment->id)
            ->with('submission')
            ->get()
            ->all();
    }

    /**
     * @param  list<array{key: string, enrolment: string|null, group: string|null, members: list<string>}>  $pool
     * @return array{booked: int, short: bool}
     */
    private function fill(Assignment $assignment, SubmissionVersion $version, array $pool, int $want): array
    {
        $held = PeerReviewPool::authors($version);
        $booked = $this->bookings($version);
        $needed = max(0, $want - $booked->filter(fn (SubmissionReview $row): bool => $row->state->covers())->count());
        $next = 1 + (int) $booked->max('alias');
        $made = 0;

        foreach (PeerReviewPool::orderedFrom($pool, $held) as $unit) {
            if ($needed === 0) {
                break;
            }

            if ($this->engaged($booked, $unit) || array_intersect($unit['members'], $held) !== []) {
                continue;
            }

            SubmissionReview::forceCreate([
                'assignment_id' => $assignment->id,
                'submission_version_id' => $version->id,
                'reviewer_enrolment_id' => $unit['enrolment'],
                'reviewer_group_id' => $unit['group'],
                'alias' => $next++,
                'state' => PeerReviewState::Assigned->value,
                'assigned_at' => now(),
            ]);
            $needed--;
            $made++;
        }

        return ['booked' => $made, 'short' => $needed > 0];
    }

    /** @param  Collection<int, SubmissionReview>  $booked */
    private function engaged(Collection $booked, array $unit): bool
    {
        if ($unit['group'] !== null) {
            return $booked->contains(fn (SubmissionReview $row) => $row->reviewer_group_id === $unit['group']);
        }

        return $booked->contains(fn (SubmissionReview $row) => $row->reviewer_enrolment_id === $unit['enrolment']);
    }

    /** @return Collection<int, SubmissionReview> */
    private function bookings(SubmissionVersion $version): Collection
    {
        return SubmissionReview::where('submission_version_id', $version->id)
            ->get(['id', 'alias', 'state', 'reviewer_enrolment_id', 'reviewer_group_id']);
    }

    /**
     * A booking whose window has shut is closed on the record rather than left looking outstanding, so the lecturer
     * reads the shortfall they actually have instead of work that will never arrive.
     *
     * @param  array<string, mixed>  $plan
     */
    private function expire(Assignment $assignment, array $plan): void
    {
        $now = CarbonImmutable::now(config('app.timezone'));

        if (PeerReviewSettings::open($plan, $now, $assignment)) {
            return;
        }

        SubmissionReview::where('assignment_id', $assignment->id)
            ->where('state', PeerReviewState::Assigned->value)
            ->update(['state' => PeerReviewState::Expired->value]);
    }
}
