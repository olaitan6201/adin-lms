<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\PeerReviewState;
use App\Models\AssessmentScore;
use App\Models\SubmissionReview;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\BuildsPeerReview;

/**
 * The write side of peer review, at the two boundaries that matter: who may write at all, and what a written review
 * is allowed to change. A peer figure is a row on `submission_reviews` and never reaches the mark ledger — the
 * second-to-last test exists to hold that claim. Handing in queues an originality check owned by the integrity
 * flow, so the queue is faked here; nothing in this scope dispatches a job.
 */
class PeerReviewWritingTest extends ScoredAssignmentCase
{
    use BuildsPeerReview;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->servePeerReviews();
    }

    public function test_a_learner_cannot_write_onto_their_own_script_even_when_a_row_names_them(): void
    {
        $fixture = $this->scoredAssignment();
        $this->enrolScripts($fixture['assignment'], 3);
        $this->planPeerReview($fixture['assignment']);
        $version = $this->newestScript($fixture['version']);
        $review = $this->bookReview($version, $version->submission->enrolment_id);

        $this->as($this->member->student->user)->post("/peer-reviews/$review->id", [
            'comment' => 'I wrote this and I rate it highly.',
            'selections' => $this->selections($fixture['rubric']),
        ])->assertSessionHasErrors('review')->assertRedirect();

        $fresh = $review->fresh();
        $this->assertSame(PeerReviewState::Assigned, $fresh->state);
        $this->assertNull($fresh->points);
        $this->assertNull($fresh->submitted_at);
        $this->assertSame(0, AssessmentScore::count());
    }

    public function test_a_review_belongs_to_the_booked_party_and_to_its_own_window(): void
    {
        $fixture = $this->scoredAssignment();
        $roster = $this->enrolScripts($fixture['assignment'], 3);
        $this->planPeerReview($fixture['assignment'], [
            'peer_review_opens_at' => $this->peerStamp(-1),
            'peer_review_closes_at' => $this->peerStamp(2),
        ]);
        $this->pairPeers($fixture['assignment']);
        $review = SubmissionReview::where('reviewer_enrolment_id', $roster[1]->id)->firstOrFail();
        $body = ['comment' => 'Someone else is booked on this.', 'selections' => $this->selections($fixture['rubric'])];

        $this->as($this->member->student->user)->get("/peer-reviews/$review->id")->assertForbidden();
        $this->as($this->member->student->user)->post("/peer-reviews/$review->id", $body)->assertForbidden();
        $this->as($roster[1]->student->user)->get("/peer-reviews/$review->id")
            ->assertInertia(fn (Page $page) => $page
                ->where('review.state', 'assigned')
                ->where('review.stateLabel', 'Assigned')
                ->where('review.write', true));

        $this->travel(4)->hours();
        $this->as($roster[1]->student->user)->post("/peer-reviews/$review->id", [
            'comment' => 'Late for the review window.',
            'selections' => $this->selections($fixture['rubric']),
        ])->assertSessionHasErrors('peer_review_opens_at');
        $this->assertSame(PeerReviewState::Assigned, $review->fresh()->state);
    }

    public function test_anonymous_review_reaches_the_author_as_a_pseudonym_and_never_as_a_person(): void
    {
        $fixture = $this->scoredAssignment();
        $roster = $this->enrolScripts($fixture['assignment'], 3);
        $this->planPeerReview($fixture['assignment']);
        $this->pairPeers($fixture['assignment']);
        $script = $this->newestScript($fixture['version']);
        $review = SubmissionReview::where('submission_version_id', $script->id)
            ->where('reviewer_enrolment_id', '!=', $this->member->id)
            ->orderBy('alias')
            ->firstOrFail();
        $reviewer = $review->reviewer->student->user;

        $this->as($reviewer)->post("/peer-reviews/$review->id", [
            'comment' => 'The claim is clear; cite one more source.',
            'selections' => $this->selections($fixture['rubric']),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(PeerReviewState::Submitted, $review->fresh()->state);
        $desk = $this->pageProps(fn () => $this->as($reviewer)->get("/peer-reviews/$review->id")->assertOk());
        $this->assertStringNotContainsString($this->member->id, $desk, 'A blind plan hides whose essay is being read.');
        $this->assertStringNotContainsString((string) $this->member->student->matric_number, $desk);
        $this->assertStringContainsString('Anonymous submission', $desk);

        $this->travel(2)->days();
        $this->as($this->member->student->user)->get('/student/assignments')
            ->assertInertia(fn (Page $page) => $page
                ->has('reviews.received', 1)
                ->where('reviews.received.0.alias', 'Reviewer 1')
                ->where('reviews.received.0.comment', 'The claim is clear; cite one more source.')
                ->missing('reviews.received.0.points')
                ->missing('reviews.received.0.reviewer')
                ->missing('reviews.received.0.matric')
                ->missing('reviews.received.0.enrolment'));
        $author = $this->pageProps(
            fn () => $this->as($this->member->student->user)->get('/student/assignments')->assertOk(),
        );
        $this->assertStringNotContainsString($roster[1]->id, $author, 'The author is never told who wrote the review.');
        $this->assertStringNotContainsString((string) $roster[1]->student->matric_number, $author);
    }

    public function test_a_visible_plan_names_the_author_to_the_reviewer_and_still_holds_their_name_back(): void
    {
        $fixture = $this->scoredAssignment();
        $this->enrolScripts($fixture['assignment'], 3);
        $this->planPeerReview($fixture['assignment'], ['peer_review_blind' => 0]);
        $this->pairPeers($fixture['assignment']);
        $script = $this->newestScript($fixture['version']);
        $review = SubmissionReview::where('submission_version_id', $script->id)
            ->where('reviewer_enrolment_id', '!=', $this->member->id)
            ->orderBy('alias')
            ->firstOrFail();

        $props = $this->pageProps(
            fn () => $this->as($review->reviewer->student->user)->get("/peer-reviews/$review->id")->assertOk(),
        );
        $this->assertStringContainsString((string) $this->member->student->matric_number, $props);
        $this->assertStringNotContainsString($review->reviewer_enrolment_id, $props);
    }

    public function test_a_written_review_leaves_the_mark_ledger_exactly_as_the_learner_found_it(): void
    {
        $fixture = $this->scoredAssignment();
        $roster = $this->enrolScripts($fixture['assignment'], 3);
        $script = $this->newestScript($fixture['version']);
        $this->planPeerReview($fixture['assignment'], [
            'peer_review_influence' => 'weighted',
            'peer_review_weight' => 40,
        ]);
        $this->as($this->marker)->post("/submission-versions/$script->id/marks", [
            'reason' => 'Marked before any peer read it.',
            'release' => 1,
            'selections' => $this->selections($fixture['rubric'], 1, 1),
        ])->assertSessionHasNoErrors();
        $before = $this->ledgerRow();
        $this->pairPeers($fixture['assignment']);
        $review = SubmissionReview::where('submission_version_id', $script->id)
            ->where('reviewer_enrolment_id', $roster[1]->id)
            ->firstOrFail();

        $this->as($roster[1]->student->user)->post("/peer-reviews/$review->id", [
            'comment' => 'Strong on the evidence.',
            'selections' => $this->selections($fixture['rubric'], 0, 0),
        ])->assertSessionHasNoErrors();
        $this->assertTrue(
            BigDecimal::of((string) $review->fresh()->points)->isEqualTo(0),
            'The peer figure is stored on the review row itself.',
        );

        $this->assertSame(1, AssessmentScore::count(), 'A peer figure is never written as a mark.');
        $this->assertSame($before, $this->ledgerRow());
        $this->as($this->marker)->get($this->peerDeskUrl($fixture['assignment']))
            ->assertInertia(fn (Page $page) => $page
                ->where('assignment.id', $fixture['assignment']->id)
                ->where('assignment.groupWork', false)
                ->where('desk.peer.influence', 'weighted')
                ->where('desk.peer.weight', 40)
                ->where('desk.rows.0.version', $script->id)
                ->where('desk.rows.0.aggregate.reviews', 1)
                ->where('desk.rows.0.aggregate.mean', '0.00')
                ->where('desk.rows.0.reviews.0.alias', 'Reviewer 1')
                ->where('desk.rows.1.reviews.0.reviewer.matric', (string) $roster[2]->student->matric_number)
                ->where('desk.counts.scripts', 3)
                ->where('desk.counts.written', 1)
                ->where('desk.counts.waiting', 5));
    }

    public function test_a_written_review_is_a_record_and_a_declined_booking_leaves_the_author_covered(): void
    {
        $fixture = $this->scoredAssignment();
        $this->enrolScripts($fixture['assignment'], 4);
        $this->planPeerReview($fixture['assignment']);
        $this->pairPeers($fixture['assignment']);
        $written = SubmissionReview::orderBy('alias')->firstOrFail();
        $review = [
            'comment' => 'Read once, read fairly.',
            'selections' => $this->selections($fixture['rubric']),
        ];

        $this->as($written->reviewer->student->user)->post("/peer-reviews/$written->id", $review)
            ->assertSessionHasNoErrors();
        $this->as($written->reviewer->student->user)->post("/peer-reviews/$written->id", [
            'comment' => 'A second thought.',
            'selections' => $this->selections($fixture['rubric'], 0, 0),
        ])->assertSessionHasErrors('review');

        $declined = SubmissionReview::where('state', PeerReviewState::Assigned->value)
            ->where('submission_version_id', '!=', $written->submission_version_id)
            ->firstOrFail();
        $this->as($declined->reviewer->student->user)->post("/peer-reviews/$declined->id/decline")
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(PeerReviewState::Declined, $declined->fresh()->state);
        $this->assertNotNull($declined->fresh()->declined_at);
        $this->assertSame(1, SubmissionReview::where('submission_version_id', $declined->submission_version_id)
            ->where('state', PeerReviewState::Declined->value)->count());

        $this->pairPeers($fixture['assignment']);
        $this->assertSame(9, SubmissionReview::count());
        $this->assertSame(2, SubmissionReview::where('submission_version_id', $declined->submission_version_id)
            ->where('state', PeerReviewState::Assigned->value)->count(), 'The author is paired up again.');
        $this->assertSame(PeerReviewState::Submitted, $written->fresh()->state);
    }

    /**
     * The mark ledger as a learner would be affected by it, in scalars. Nothing a peer writes may move any of it,
     * so the same snapshot has to come back out of the table afterwards.
     *
     * @return array<string, string|null>
     */
    private function ledgerRow(): array
    {
        $score = AssessmentScore::sole();

        return [
            'points' => (string) $score->points,
            'revision' => (string) $score->revision,
            'reason' => (string) $score->reason,
            'feedback' => (string) $score->feedback,
            'released' => $score->released_at?->toIso8601String(),
            'changed' => $score->changed_at->toIso8601String(),
        ];
    }

    /**
     * The whole page a learner is handed, as the browser would receive it. Anonymity is a property of the payload,
     * so the check reads the payload rather than a list of keys somebody remembered to write down.
     *
     * @param  callable(): TestResponse  $read
     */
    private function pageProps(callable $read): string
    {
        $page = [];

        $read()->assertInertia(function (Page $assert) use (&$page): Page {
            $page = $assert->toArray();

            return $assert;
        });

        return (string) json_encode($page, JSON_UNESCAPED_SLASHES);
    }
}
