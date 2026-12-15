<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Enums\Assessment\PeerReviewState;
use App\Models\AssessmentItem;
use App\Models\GroupMember;
use App\Models\SubmissionReview;
use App\Models\User;
use App\Policies\AssessmentItemPolicy;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes a review, and stands the reviewer down from one. Both acts belong to the booked party only, both answer
 * to the assignment's own window, and both leave `assessment_scores` untouched: a peer score is a figure on a
 * review row, and the only way it reaches a mark is a lecturer recording one.
 */
final class SubmitPeerReview
{
    public function __construct(
        private ScoredRubric $rubric,
        private ScoreLedger $ledger,
        private AssessmentItemPolicy $access,
    ) {}

    /**
     * @param  array{comment?: string|null, points?: string|null, selections?: list<array<string, string>>}  $data
     */
    public function run(SubmissionReview $review, User $actor, array $data): void
    {
        DB::transaction(function () use ($actor, $data, $review): void {
            $locked = SubmissionReview::lockForUpdate()->findOrFail($review->id);
            $assignment = $locked->version->submission->assignment;
            $item = $assignment->item;
            PeerReviewSettings::gate($assignment);
            $this->assertWritable($locked);
            $this->assertDistinct($locked, $actor);
            $scored = $this->rubric->score($item->rubric, $data['selections'] ?? []);
            $points = $scored['feedback'] === [] ? (string) ($data['points'] ?? '0') : $scored['points'];
            $this->assertPoints($item, $points);

            $locked->forceFill([
                'state' => PeerReviewState::Submitted,
                'rubric_selections' => $data['selections'] ?? [],
                'comment' => $data['comment'] ?? null,
                'points' => $points,
                'submitted_at' => now(),
                'submitted_by' => $actor->id,
            ])->save();
            $this->ledger->audit(AssessmentEvent::PeerReviewSubmitted, $locked, $actor->id, [
                'version' => $locked->submission_version_id,
                'alias' => $locked->alias,
                'points' => DeskPoints::show($points),
                'influence' => $assignment->peerReview()['influence']->value,
            ]);
        });
    }

    /**
     * Standing down is a decision the booking records, not a deletion: the author still has the reviews the plan
     * promised from whoever else was paired, and the lecturer sees that this party declined rather than dawdled.
     */
    public function decline(SubmissionReview $review, User $actor): void
    {
        DB::transaction(function () use ($actor, $review): void {
            $locked = SubmissionReview::lockForUpdate()->findOrFail($review->id);
            PeerReviewSettings::gate($locked->version->submission->assignment);
            $this->assertWritable($locked);
            $this->assertDistinct($locked, $actor);

            $locked->forceFill([
                'state' => PeerReviewState::Declined,
                'declined_at' => now(),
                'declined_by' => $actor->id,
            ])->save();
            $this->ledger->audit(AssessmentEvent::PeerReviewDeclined, $locked, $actor->id, [
                'version' => $locked->submission_version_id,
                'alias' => $locked->alias,
            ]);
        });
    }

    /**
     * The write repeats the check the pairing made, because the pairing is not the only thing that can put a row
     * in the table and a booking is not proof of distance. Three parties have to stay apart: the enrolments this
     * account holds, whoever the booking names, and everyone who stood behind the script.
     */
    private function assertDistinct(SubmissionReview $review, User $actor): void
    {
        $item = $review->version->submission->assignment->item;
        $own = $this->access->learner($actor, $item->gradebook->offering_id)->pluck('id')->all();
        $booked = $review->reviewer_enrolment_id === null ? [] : [$review->reviewer_enrolment_id];
        $team = $review->reviewer_group_id === null
            ? []
            : GroupMember::where('group_id', $review->reviewer_group_id)->pluck('enrolment_id')->all();

        if (array_intersect([...$own, ...$booked, ...$team], AssignPeerReviews::authors($review->version)) !== []) {
            throw ValidationException::withMessages(['review' => 'A reviewer cannot assess their own submission.']);
        }
    }

    /**
     * A written review is a record, not a draft, and a declined booking is closed: re-opening either would move a
     * figure the author may already have read, so a correction belongs to the lecturer who set the plan.
     */
    private function assertWritable(SubmissionReview $review): void
    {
        if ($review->state === PeerReviewState::Submitted) {
            throw ValidationException::withMessages(['review' => 'This review is already written.']);
        }

        if ($review->state === PeerReviewState::Declined) {
            throw ValidationException::withMessages(['review' => 'This booking was declined.']);
        }
    }

    private function assertPoints(AssessmentItem $item, string $points): void
    {
        $value = BigDecimal::of($points);

        if ($value->isNegative() || $value->isGreaterThan((string) $item->maximum_score)) {
            throw ValidationException::withMessages(['points' => 'Points outside the item range.']);
        }
    }
}
