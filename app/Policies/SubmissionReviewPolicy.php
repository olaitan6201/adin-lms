<?php

namespace App\Policies;

use App\Models\AssessmentItem;
use App\Models\GroupMember;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may act on a booked peer review, and how much of it each of them sees.
 *
 * The booked party holds the review and nobody else may write it: the named learner for an individual booking,
 * any member for a team one, since it was the whole study group that was paired. The staff reader is the same
 * authority that marks the assignment — the teaching allocation over the offering, or the institution-scoped
 * examination permission — and is the only reader that decodes a pseudonym into a person. A learner who owns the
 * reviewed work may read the review back as feedback, and still never learns whose it was.
 */
class SubmissionReviewPolicy
{
    public function __construct(private AssessmentItemPolicy $access) {}

    public function reviews(User $user, SubmissionReview $review): bool
    {
        return $this->holdings($user, $review)->exists();
    }

    public function reads(User $user, SubmissionReview $review): bool
    {
        return $this->reviews($user, $review) || $this->decodes($user, $review);
    }

    /** The only gate that may reveal a reviewer's identity. */
    public function decodes(User $user, SubmissionReview $review): bool
    {
        return $this->access->administers($user, $this->item($review));
    }

    /** Read-back of a written review to the learner whose work it assesses, without the reviewer's identity. */
    public function returnsTo(User $user, SubmissionReview $review): bool
    {
        if ($review->submitted_at === null) {
            return false;
        }

        $held = $this->access->learner($user, $this->offering($review))->select('id');

        return SubmissionRecipient::where('version_id', $review->submission_version_id)
            ->whereIn('enrolment_id', $held)
            ->exists();
    }

    /**
     * The roster rows this user holds that carry this booking. Answering through the learner scope is what bounds
     * it: a withdrawn enrolment holds nothing, and an enrolment in another course cannot be reached by a review
     * booked outside its own offering.
     */
    private function holdings(User $user, SubmissionReview $review): Builder
    {
        $held = $this->access->learner($user, $this->offering($review));

        if ($review->reviewer_group_id === null) {
            return $held->where('id', $review->reviewer_enrolment_id);
        }

        $team = GroupMember::where('group_id', $review->reviewer_group_id)->select('enrolment_id');

        return $held->whereIn('id', $team);
    }

    private function offering(SubmissionReview $review): string
    {
        return $this->item($review)->gradebook->offering_id;
    }

    private function item(SubmissionReview $review): AssessmentItem
    {
        return $review->version->submission->assignment->item;
    }
}
