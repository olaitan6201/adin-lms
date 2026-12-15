<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\PeerReviewState;
use App\Models\Enrolment;
use App\Models\GroupMember;
use App\Models\SubmissionFile;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The learner's side of peer review: what they have been asked to write, and what has been written about them.
 *
 * This class is the anonymity boundary. It reads a review through the booking only, and it has no query path to a
 * reviewer's enrolment, matric number or account — the pseudonym is all it can produce. When the plan is not
 * anonymous the author's own roster row is offered instead, because the lecturer chose to name them.
 */
final class PeerReviewReader
{
    /**
     * @return array{assigned: list<array<string, mixed>>, received: list<array<string, mixed>>}
     */
    public function for(User $user): array
    {
        $held = $this->held($user);

        return [
            'assigned' => $this->bookings($held)->all(),
            'received' => $this->received($held)->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function desk(SubmissionReview $review, User $user): array
    {
        $assignment = $review->version->submission->assignment;
        $plan = $assignment->peerReview();
        $closed = PeerReviewSettings::closed($plan, $assignment);
        $state = $review->shownState($closed);

        return [
            'id' => $review->id,
            'alias' => $review->aliasLabel(),
            'title' => $assignment->item->title,
            'code' => (string) $assignment->item->gradebook->offering->curriculumCourse?->course?->code,
            'state' => $state->value,
            'stateLabel' => $state->label(),
            'blind' => $plan['blind'],
            'work' => $plan['blind'] ? 'Anonymous submission' : $this->authorLabel($review),
            'body' => $review->version->body,
            'files' => $this->files($review),
            'rubric' => $assignment->item->rubric,
            'maximum' => DeskPoints::show((string) $assignment->item->maximum_score),
            'review' => $review->submitted_at === null ? null : [
                'comment' => $review->comment,
                'points' => $review->points === null ? null : DeskPoints::show((string) $review->points),
                'selections' => $review->rubric_selections ?? [],
                'written' => $review->submitted_at->toIso8601String(),
            ],
            'write' => $state->outstanding() && ! $closed,
            'submit' => route('peer-reviews.submit', $review, false),
            'decline' => route('peer-reviews.decline', $review, false),
        ];
    }

    /** The enrolments this learner holds, and the teams those enrolments sit in. */
    private function held(User $user): Collection
    {
        return Enrolment::whereHas('student', fn (Builder $q) => $q->where('user_id', $user->id))->get(['id']);
    }

    /**
     * @param  Collection<int, Enrolment>  $held
     * @return Collection<int, array<string, mixed>>
     */
    private function bookings(Collection $held): Collection
    {
        $teams = GroupMember::whereIn('enrolment_id', $held->pluck('id'))->pluck('group_id');

        return SubmissionReview::query()
            ->where(fn (Builder $q) => $q->whereIn('reviewer_enrolment_id', $held->pluck('id'))
                ->orWhereIn('reviewer_group_id', $teams))
            ->with('version.submission.assignment.item.gradebook.offering.curriculumCourse.course')
            ->orderBy('assigned_at')
            ->get()
            ->filter(fn (SubmissionReview $review): bool => $review->version->submission->assignment
                ->peerReview()['enabled'])
            ->map(fn (SubmissionReview $review): array => $this->row($review));
    }

    /** @return array<string, mixed> */
    private function row(SubmissionReview $review): array
    {
        $assignment = $review->version->submission->assignment;
        $plan = $assignment->peerReview();
        $closed = PeerReviewSettings::closed($plan, $assignment);
        $state = $review->shownState($closed);

        return [
            'id' => $review->id,
            'title' => $assignment->item->title,
            'code' => (string) $assignment->item->gradebook->offering->curriculumCourse?->course?->code,
            'state' => $state->value,
            'stateLabel' => $state->label(),
            'work' => $plan['blind'] ? 'Anonymous submission' : $this->authorLabel($review),
            'href' => $state->outstanding() && ! $closed ? route('peer-reviews.show', $review, false) : null,
        ];
    }

    /**
     * The reviews written about this learner's own hand-ins. The pseudonym and the words are returned; a peer's
     * numeric figure is not, because the mark that counts is the one a lecturer released. Feedback is held back
     * until the reviewing window has run out, so a learner cannot revise a still-open submission against it.
     *
     * @param  Collection<int, Enrolment>  $held
     * @return Collection<int, array<string, mixed>>
     */
    private function received(Collection $held): Collection
    {
        $scripts = SubmissionRecipient::whereIn('enrolment_id', $held->pluck('id'))->select('version_id');

        return SubmissionReview::where('state', PeerReviewState::Submitted->value)
            ->whereIn('submission_version_id', $scripts)
            ->with('version.submission.assignment.item')
            ->orderBy('submission_version_id')
            ->orderBy('alias')
            ->get(['id', 'submission_version_id', 'alias', 'comment'])
            ->filter(fn (SubmissionReview $review): bool => PeerReviewSettings::closed(
                $review->version->submission->assignment->peerReview(),
                $review->version->submission->assignment,
            ))
            ->map(fn (SubmissionReview $review): array => [
                'id' => $review->id,
                'alias' => $review->aliasLabel(),
                'title' => $review->version->submission->assignment->item->title,
                'comment' => $review->comment,
            ]);
    }

    private function authorLabel(SubmissionReview $review): string
    {
        $team = $review->version->submission->group;

        if ($team !== null) {
            return $team->name;
        }

        $matric = SubmissionRecipient::where('version_id', $review->submission_version_id)
            ->with('enrolment.student:id,matric_number')
            ->get()
            ->pluck('enrolment.student.matric_number')
            ->filter()
            ->first();

        return $matric === null ? 'Unnamed submission' : (string) $matric;
    }

    /** @return list<array{id: string, href: string}> */
    private function files(SubmissionReview $review): array
    {
        return SubmissionFile::where('version_id', $review->submission_version_id)
            ->get(['file_id'])
            ->map(fn (SubmissionFile $file): array => [
                'id' => $file->file_id,
                'href' => route('peer-reviews.files', [$review, $file->file_id], false),
            ])
            ->all();
    }
}
