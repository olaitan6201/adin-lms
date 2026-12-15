<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\PeerReviewState;
use App\Models\Assignment;
use App\Models\Enrolment;
use App\Models\GroupMember;
use App\Models\StudyGroup;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionReview;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\BuildsPeerReview;

/**
 * The pairing side of peer review: the plan a lecturer sets, and the bookings that follow from it.
 *
 * These are the two properties the rest of the feature rests on — every script gets exactly the reviewers asked
 * for, and no party is ever booked onto work it stood behind. Handing in queues an originality check that belongs
 * to the integrity flow, so the queue is faked here and nothing in this scope dispatches a job.
 */
class PeerReviewPairingTest extends ScoredAssignmentCase
{
    use BuildsPeerReview;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->servePeerReviews();
    }

    public function test_the_settings_door_refuses_a_plan_the_roster_cannot_fill(): void
    {
        $fixture = $this->scoredAssignment();

        $this->as($this->marker)->post($this->peerDeskUrl($fixture['assignment']), [
            'peer_review_enabled' => 1,
            'peer_review_reviewers' => 2,
            'peer_review_blind' => 1,
            'peer_review_influence' => 'advisory',
        ])->assertSessionHasErrors('peer_review_reviewers');

        $this->assertNull(Assignment::firstOrFail()->peer_review);
    }

    public function test_the_settings_door_records_the_plan_and_keeps_peer_review_advisory_unless_told_otherwise(): void
    {
        $fixture = $this->scoredAssignment();
        $this->enrolScripts($fixture['assignment'], 4);
        $this->planPeerReview($fixture['assignment'], [
            'peer_review_reviewers' => 3,
            'peer_review_blind' => 0,
            'peer_review_influence' => 'weighted',
            'peer_review_weight' => 25,
        ]);

        $expected = [
            'enabled' => true,
            'reviewers_per_submission' => 3,
            'blind' => false,
            'influence' => 'weighted',
            'weight' => 25,
        ];
        $stored = array_intersect_key(Assignment::firstOrFail()->peer_review, array_flip(array_keys($expected)));

        // The column is jsonb on a server engine, which keeps no key order, so the plan is read as a set of fields.
        ksort($expected);
        ksort($stored);
        $this->assertSame($expected, $stored);

        $this->as($this->marker)->get($this->peerDeskUrl($fixture['assignment']))
            ->assertInertia(fn (Page $page) => $page
                ->where('desk.peer.reviewers', 3)
                ->where('desk.peer.blind', false)
                ->where('desk.peer.influence', 'weighted')
                ->where('desk.peer.weight', 25)
                ->where('desk.peer.open', true)
                ->where('assignment.groupWork', false));

        $this->withdrawPeerReview($fixture['assignment']);
        $this->assertNull(Assignment::firstOrFail()->peer_review);
        $this->assertSame(0, SubmissionReview::count());
    }

    public function test_pairing_books_the_named_reviewers_for_every_script_and_never_onto_their_own_work(): void
    {
        $fixture = $this->scoredAssignment();
        $roster = $this->enrolScripts($fixture['assignment'], 4);
        $this->planPeerReview($fixture['assignment'], ['peer_review_reviewers' => 2]);
        $this->pairPeers($fixture['assignment']);
        $this->as($this->marker)->get($this->peerDeskUrl($fixture['assignment']))
            ->assertInertia(fn (Page $page) => $page
                ->where('flash', '8 reviews booked.')
                ->where('desk.counts.booked', 4)
                ->where('desk.counts.written', 0));

        $this->assertSame(8, SubmissionReview::count());

        foreach ($this->peerScripts($fixture['assignment']) as $version) {
            $reviews = SubmissionReview::where('submission_version_id', $version->id)->get();
            $held = SubmissionRecipient::where('version_id', $version->id)->pluck('enrolment_id');
            $this->assertCount(2, $reviews);
            $this->assertSame([1, 2], $reviews->sortBy('alias')->pluck('alias')->all());
            $this->assertSame(
                [],
                $reviews->pluck('reviewer_enrolment_id')->intersect($held)->all(),
                'A reviewer is never booked onto the script they are standing behind.',
            );
            $this->assertEqualsCanonicalizing(
                [$version->submission->enrolment_id],
                $held->all(),
                'The script a reviewer is booked on is one the roster party actually handed in.',
            );
            $this->assertSame([], $reviews->pluck('reviewer_enrolment_id')->duplicates()->all());
            $this->assertNull($reviews->first()->submitted_at);
        }

        $this->assertSame([2, 2, 2, 2], array_map(
            fn (Enrolment $learner): int => SubmissionReview::where('reviewer_enrolment_id', $learner->id)->count(),
            $roster,
        ), 'The rotation spreads the reviews over the roster instead of loading them onto one learner.');
    }

    public function test_pairing_runs_again_without_duplicating_a_booking_or_dropping_a_written_review(): void
    {
        $fixture = $this->scoredAssignment();
        $this->enrolScripts($fixture['assignment'], 4);
        $this->planPeerReview($fixture['assignment']);
        $this->pairPeers($fixture['assignment']);
        $before = SubmissionReview::orderBy('alias')->get()->pluck('id')->all();
        $written = SubmissionReview::orderBy('alias')->firstOrFail();

        $this->as($written->reviewer->student->user)->post("/peer-reviews/$written->id", [
            'comment' => 'The claim holds; the sourcing is thin.',
            'selections' => $this->selections($fixture['rubric']),
        ])->assertSessionHasNoErrors();
        $this->pairPeers($fixture['assignment']);

        $after = SubmissionReview::orderBy('alias')->get()->pluck('id')->all();
        // Two reviewers per script share an alias, so the engine decides which row of a pair comes first.
        $this->assertEqualsCanonicalizing($before, $after, 'Work already handed in to nobody new leaves the second run unchanged.');
        $this->assertSame(PeerReviewState::Submitted, SubmissionReview::findOrFail($written->id)->state);
        $this->assertSame(8, SubmissionReview::count());
    }

    /**
     * The notice a lecturer reads after a pairing run states its own count, so the sentence has to agree with one
     * replacement booking as well as with a full round of them.
     */
    public function test_a_declined_booking_is_replaced_by_one_review_and_the_notice_counts_it_alone(): void
    {
        $fixture = $this->scoredAssignment();
        $this->enrolScripts($fixture['assignment'], 4);
        $this->planPeerReview($fixture['assignment']);
        $this->pairPeers($fixture['assignment']);

        $declined = SubmissionReview::orderBy('alias')->firstOrFail();
        $script = $declined->submission_version_id;

        $this->as($declined->reviewer->student->user)->post("/peer-reviews/$declined->id/decline")
            ->assertSessionHasNoErrors()
            ->assertRedirect('/student/assignments');
        $this->as($this->marker)->post($this->peerDeskUrl($fixture['assignment']).'/assign')
            ->assertSessionHasNoErrors()
            ->assertRedirect()
            ->assertSessionHas('status', '1 review booked.');

        $this->assertSame(PeerReviewState::Declined, $declined->fresh()->state, 'A declined booking is kept as history, not rewritten.');
        $this->assertSame(9, SubmissionReview::count());
        $this->assertSame(
            [1, 2, 3],
            SubmissionReview::where('submission_version_id', $script)->orderBy('alias')->pluck('alias')->all(),
            'The replacement takes the next pseudonym rather than the declined one.');
    }

    public function test_a_shut_window_closes_the_outstanding_bookings_and_frees_the_written_review(): void
    {
        $fixture = $this->scoredAssignment();
        $this->enrolScripts($fixture['assignment'], 4);
        $this->planPeerReview($fixture['assignment'], ['peer_review_closes_at' => $this->peerStamp(2)]);
        $this->pairPeers($fixture['assignment']);

        $written = SubmissionReview::orderBy('alias')->firstOrFail();
        $outstanding = SubmissionReview::where('id', '!=', $written->id)
            ->where('state', PeerReviewState::Assigned->value)
            ->firstOrFail();
        $reviewer = $written->reviewer->student->user;
        $author = SubmissionRecipient::where('version_id', $written->submission_version_id)
            ->firstOrFail()->enrolment->student->user;

        $this->as($reviewer)->post("/peer-reviews/$written->id", [
            'comment' => 'The argument is sound; the evidence needs one more source.',
            'selections' => $this->selections($fixture['rubric']),
        ])->assertSessionHasNoErrors();

        // A live window keeps a written review with its reviewer and leaves the next booking open.
        $this->assertSame('Written', $this->bookingRow($reviewer, $written)['stateLabel']);
        $this->assertNotNull($this->bookingRow($outstanding->reviewer->student->user, $outstanding)['href']);
        $this->as($author)->get('/student/assignments')
            ->assertInertia(fn (Page $page) => $page->where('reviews.received', []));

        $this->travel(3)->hours();

        $this->assertSame('Closed', $this->bookingRow($outstanding->reviewer->student->user, $outstanding)['stateLabel']);
        $this->assertNull($this->bookingRow($outstanding->reviewer->student->user, $outstanding)['href']);
        $this->as($outstanding->reviewer->student->user)->get('/peer-reviews/'.$outstanding->id)
            ->assertInertia(fn (Page $page) => $page
                ->where('review.state', 'expired')
                ->where('review.stateLabel', 'Closed')
                ->where('review.write', false));
        $this->as($this->marker)->get($this->peerDeskUrl($fixture['assignment']))
            ->assertInertia(fn (Page $page) => $page
                ->where('desk.peer.closed', true)
                ->where('desk.counts.written', 1)
                ->where('desk.counts.waiting', 0));
        $this->as($author)->get('/student/assignments')
            ->assertInertia(fn (Page $page) => $page
                ->has('reviews.received', 1)
                ->where('reviews.received.0.alias', 'Reviewer 1')
                ->where('reviews.received.0.comment', 'The argument is sound; the evidence needs one more source.')
                ->missing('reviews.received.0.points'));
    }

    /**
     * One learner's register row for one booking, read by id because the pairing decides the order bookings were
     * made in and a test that counts positions would be reading whichever booking the rotation happened to write first.
     *
     * @return array<string, mixed>
     */
    private function bookingRow(User $learner, SubmissionReview $booking): array
    {
        $rows = $this->as($learner)->get('/student/assignments')
            ->assertOk()
            ->viewData('page')['props']['reviews']['assigned'];

        return collect($rows)->firstWhere('id', $booking->id);
    }

    public function test_a_group_script_is_reviewed_only_by_groups_that_share_nobody_with_it(): void
    {
        $own = StudyGroup::forceCreate(['offering_id' => $this->offering->id, 'name' => 'Team A']);
        $fixture = $this->scoredAssignment(true, $own);

        foreach ($this->studyTeams(2) as $team) {
            $this->handInTeam($fixture['assignment'], $team);
        }

        $this->planPeerReview($fixture['assignment'], ['peer_review_reviewers' => 2]);
        $this->pairPeers($fixture['assignment']);

        $this->assertSame(6, SubmissionReview::count());

        foreach ($this->peerScripts($fixture['assignment']) as $version) {
            $held = array_merge(
                SubmissionRecipient::where('version_id', $version->id)->pluck('enrolment_id')->all(),
                GroupMember::where('group_id', $version->submission->group_id)->pluck('enrolment_id')->all(),
            );
            $reviews = SubmissionReview::where('submission_version_id', $version->id)->orderBy('alias')->get();
            $this->assertCount(2, $reviews);
            $this->assertSame([1, 2], $reviews->pluck('alias')->all());
            $this->assertNotSame($version->submission->group_id, $reviews[0]->reviewer_group_id);

            foreach ($reviews as $review) {
                $this->assertNull($review->reviewer_enrolment_id, 'A team writes one review, not one per member.');
                $members = GroupMember::where('group_id', $review->reviewer_group_id)->pluck('enrolment_id')->all();
                $this->assertNotSame([], $members);
                $this->assertSame([], array_intersect($members, $held));
            }
        }
    }
}
