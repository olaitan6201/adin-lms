<?php

namespace Tests\Feature\Assessment;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\BuildsPeerReview;

/**
 * The staff side of one assignment's peer review, read as the page an officer is handed: the component the
 * assignment desk links to, the private headers on the only screen that decodes a pseudonym back into a
 * matric number, the door its own settings form posts through, and the sentence the pairing leaves on the
 * board when it could not book anybody. The sibling suites drive the pairing and the write; none of them
 * names this component or reads these props.
 */
final class PeerReviewsScreenTest extends ScoredAssignmentCase
{
    use BuildsPeerReview;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->servePeerReviews();
    }

    public function test_the_desk_names_itself_and_offers_the_settings_door_of_its_own_assignment(): void
    {
        $fixture = $this->scoredAssignment();
        $assignment = $fixture['assignment'];
        $this->enrolScripts($assignment, 3);
        $this->planPeerReview($assignment);
        $course = (string) DB::table('courses')->where('id', $this->courseId())->value('code');

        $this->as($this->marker)->get($this->peerDeskUrl($assignment))
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertInertia(fn (Page $page) => $page->component('Assessments/PeerReviews')
                ->where('assignment.id', $assignment->id)
                ->where('assignment.title', $assignment->item->title)
                ->where('assignment.course', $course)
                ->where('assignment.settings', '/assignments/'.$assignment->id.'/peer-review')
                ->where('flash', null));
    }

    /**
     * A script nobody has reviewed has no peer figure, and printing zero for one reads as a mark an officer
     * would carry into the gradebook. The desk is empty here in every other column too, which is the state a
     * lecturer meets first after planning a review they have not yet run.
     */
    public function test_an_unrun_pairing_shows_the_scripts_and_no_peer_figure(): void
    {
        $fixture = $this->scoredAssignment();
        $this->enrolScripts($fixture['assignment'], 3);
        $this->planPeerReview($fixture['assignment']);

        $this->as($this->marker)->get($this->peerDeskUrl($fixture['assignment']))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page->component('Assessments/PeerReviews')
                ->where('desk.peer.enabled', true)
                ->where('desk.peer.reviewers', 2)
                ->where('desk.counts.scripts', 3)
                ->has('desk.rows.0.reviews', 0)
                ->where('desk.rows.0.aggregate.reviews', 0)
                ->where('desk.rows.0.aggregate.mean', null)
                ->where('desk.counts.booked', 0)
                ->where('desk.counts.written', 0)
                ->where('desk.counts.waiting', 0));
    }

    /**
     * The advice an officer reads when a second pairing run finds nothing left to book. The settings door
     * refuses a plan the roster cannot carry, so this notice only ever arrives from the pairing itself.
     */
    public function test_a_pairing_that_booked_nobody_new_says_so_on_the_desk_it_was_run_from(): void
    {
        $fixture = $this->scoredAssignment();
        $assignment = $fixture['assignment'];
        $this->enrolScripts($assignment, 3);
        $this->planPeerReview($assignment);
        $this->pairPeers($assignment);

        $this->as($this->marker)->post($this->peerDeskUrl($assignment).'/assign')
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->as($this->marker)->get($this->peerDeskUrl($assignment))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->where('flash', 'No new reviewer could be booked. Check that learners have submitted and that the roster has enough separate parties.')
                ->where('desk.counts.booked', 3)
                ->where('desk.counts.written', 0));
    }

    /** A toast the desk has read is not a standing claim about the pairing. */
    public function test_the_notice_the_desk_has_read_leaves_the_next_visit_clean(): void
    {
        $fixture = $this->scoredAssignment();
        $this->enrolScripts($fixture['assignment'], 3);
        $this->planPeerReview($fixture['assignment']);
        $this->pairPeers($fixture['assignment']);

        $first = $this->as($this->marker)->get($this->peerDeskUrl($fixture['assignment']))
            ->assertOk()->inertiaProps('flash');

        $this->assertIsString($first);
        $this->assertNull($this->as($this->marker)->get($this->peerDeskUrl($fixture['assignment']))
            ->assertOk()->inertiaProps('flash'));
    }

    /** Reading this desk decodes every reviewer, so the entitlement that owns the script owns the page. */
    public function test_the_desk_refuses_a_learner_who_holds_no_marking_entitlement(): void
    {
        $fixture = $this->scoredAssignment();
        $this->enrolScripts($fixture['assignment'], 3);
        $this->planPeerReview($fixture['assignment']);

        $this->as($this->member->student->user)->get($this->peerDeskUrl($fixture['assignment']))
            ->assertForbidden();
    }
}
