<?php

namespace Tests\Feature\Student;

use App\Models\User;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\BuildsCommunication;

/**
 * The learner's communication screen as the page they are handed, rather than as the query behind it: the
 * component the rail lands on, the private headers on a page carrying other people's messages, the two
 * sentences the screen makes about its own scope, and what a learner with nothing open to them is shown.
 * The sibling suite reads the panes row by row; nothing here repeats that, because a person cannot tell a
 * dropped row apart from a door that leads nowhere.
 */
final class StudentCommunicationScreenTest extends StudentOverviewCase
{
    use BuildsCommunication;

    public function test_the_page_a_learner_lands_on_names_itself_and_caches_nothing(): void
    {
        $this->loginAs('ada');

        $this->get('/student/communication')
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertInertia(fn (Page $page) => $page->component('Student/Communication')
                ->where('communication.settingsHref', '/community/notification-settings')
                ->has('communication.forums', 0)
                ->has('communication.groups', 0)
                ->has('communication.conversations', 0));
    }

    /** A learner whose courses have published nothing is promised the panes, not shown a blank board. */
    public function test_a_learner_with_nothing_open_is_told_the_page_will_fill(): void
    {
        $this->loginAs('ada');

        $this->get('/student/communication')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Student/Communication')
            ->where('communication.description', 'Nothing is open to you yet. Forums, study groups and messages appear here as your courses publish them.'));
    }

    /** The lead sentence counts every pane a learner can reach, so a pane left out misstates their own record. */
    public function test_the_lead_sentence_counts_each_pane_the_learner_has_reached(): void
    {
        $ada = $this->loginAs('ada');
        $csc101 = $this->offeringId('DEMO-CSC101-2026-1');
        $this->forum($csc101, 'Seminar questions');
        $this->studyGroup($csc101, 'Team Alpha', $this->enrolmentId($ada, $csc101));
        $this->message($this->staffId(), $ada->id, 'The clinic is open on Friday.', hours: 2);

        $this->get('/student/communication')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Student/Communication')
            ->where('communication.description', 'One course forum, one study group and one conversation across your registered courses.')
            ->has('communication.forums', 1)
            ->has('communication.groups', 1)
            ->has('communication.conversations', 1));
    }

    /**
     * The scope the screen states once under the panes. It is the only place a learner is told that a hidden
     * post and a stranger's thread are absent by design, so it is a promise the read has to keep.
     */
    public function test_the_page_states_the_scope_of_every_pane(): void
    {
        $this->loginAs('ada');

        $this->get('/student/communication')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Student/Communication')
            ->where('communication.note', 'A course forum follows your registration on that course and a group space follows your membership'
                .' in the group. Only the two people in a private message read it, and a post a moderator hides'
                .' counts nowhere on this page.'));
    }

    /** A learner met outside every registration still gets a peer, and the peer carries no door to a board. */
    public function test_a_conversation_from_outside_the_courses_arrives_without_a_writing_door(): void
    {
        $ada = $this->loginAs('ada');
        $stranger = User::factory()->create();
        $this->message($stranger->id, $ada->id, 'Welcome to the programme.', hours: 1);

        $this->get('/student/communication')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Student/Communication')
            ->where('communication.conversations.0.href', null)
            ->where('communication.conversations.0.preview', 'Welcome to the programme.'));
    }
}
