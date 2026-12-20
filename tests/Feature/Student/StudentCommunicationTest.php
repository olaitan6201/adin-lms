<?php

namespace Tests\Feature\Student;

use App\Models\User;
use App\Services\Academics\AcademicNavigation;
use Carbon\CarbonInterface;
use Tests\Support\BuildsCommunication;

/**
 * The learner's communication screen: the forums their own registrations open, the groups they are entered
 * on, and the private messages they are actually one half of.
 */
final class StudentCommunicationTest extends StudentOverviewCase
{
    use BuildsCommunication;

    public function test_the_panes_hold_this_learners_forums_and_their_own_group_space(): void
    {
        $ada = $this->loginAs('ada');
        $csc101 = $this->offeringId('DEMO-CSC101-2026-1');
        $course = $this->forum($csc101, 'Seminar questions');
        $this->forum($this->offeringId('DEMO-CSC101-2026-2'), 'A cohort this learner is not on');

        $group = $this->studyGroup($csc101, 'Team Alpha', $this->enrolmentId($ada, $csc101), $this->enrolmentId($this->tunde(), $csc101));
        $space = $this->forum($csc101, 'Team Alpha space', $group);

        $newest = now()->subHour();
        $first = $this->publish($course, 'Can the clinic move?', at: now()->subHours(2));
        $this->publish($course, 'It can after week four.', $first, at: $newest);
        $this->publish($course, 'Off topic.', at: now(), state: 'hidden');
        $this->publish($space, 'We meet on Thursdays.');

        $page = $this->data('/student/communication')['communication'];

        $this->assertSame('One course forum and one study group across your registered courses.', $page['description']);
        $this->assertSame(['Seminar questions'], array_column($page['forums'], 'name'));
        $this->assertSame(1, $page['forums'][0]['count'], 'A hidden post and a reply are neither a new thread.');
        $this->assertSame(2, $page['forums'][0]['posts']);
        $this->assertSame($this->words($newest), $page['forums'][0]['last'], 'A hidden post written later is not the newest one.');
        $this->assertSame('/community/forums/'.$course, $page['forums'][0]['href']);

        $this->assertSame(['Team Alpha'], array_column($page['groups'], 'name'));
        $this->assertSame(2, $page['groups'][0]['count']);
        $this->assertSame(1, $page['groups'][0]['posts']);
        $this->assertSame('/community/forums/'.$space, $page['groups'][0]['href']);
    }

    public function test_a_group_without_a_space_of_its_own_keeps_no_door(): void
    {
        $ada = $this->loginAs('ada');
        $csc101 = $this->offeringId('DEMO-CSC101-2026-1');
        $this->studyGroup($csc101, 'Reading circle', $this->enrolmentId($ada, $csc101));

        $groups = $this->data('/student/communication')['communication']['groups'];

        $this->assertSame(['Reading circle'], array_column($groups, 'name'));
        $this->assertSame(0, $groups[0]['posts']);
        $this->assertSame('No posts yet', $groups[0]['last']);
        $this->assertNull($groups[0]['href']);
    }

    public function test_a_conversation_is_the_pair_and_never_someone_elses_thread(): void
    {
        $ada = $this->loginAs('ada');
        $lecturer = User::where('email', 'lecturer@demo.example.test')->firstOrFail();
        $stranger = User::factory()->create();
        $csc101 = $this->offeringId('DEMO-CSC101-2026-1');

        $this->message($lecturer->id, $ada->id, 'The clinic is open on Friday.', hours: 5);
        $this->message($ada->id, $lecturer->id, "Extension please.\nI have the draft ready.", hours: 1);
        $this->message($stranger->id, $ada->id, 'Welcome to the programme.', hours: 3);
        $this->message($lecturer->id, $this->tunde()->id, 'Not for this learner.', hours: 2);

        $conversations = $this->data('/student/communication')['communication']['conversations'];
        $peer = $conversations[0];

        $this->assertCount(2, $conversations, 'Two people wrote to this learner, so there are two conversations.');
        $this->assertSame($lecturer->id, $peer['id'], 'The hour-old message is the newest of the two threads.');
        $this->assertSame('Extension please.', $peer['preview'], 'The preview is the first line of the newest message.');
        $this->assertSame('/community/courses/'.$csc101, $peer['href']);
        $this->assertSame(['The clinic is open on Friday.', 'Extension please.'.'
I have the draft ready.'], array_column($peer['messages'], 'body'), 'The thread reads oldest first.');

        $this->assertSame($stranger->id, $conversations[1]['id']);
        $this->assertNull($conversations[1]['href'], 'A person met outside every course of this learner has no board to reach.');
    }

    public function test_the_screen_is_offered_to_a_learner_only_through_their_own_record(): void
    {
        $this->get('/student/communication')->assertRedirect(route('login'));
        $this->loginAs('ada');
        $hrefs = collect(app(AcademicNavigation::class)->forUser(auth()->user()->fresh()))->pluck('href');

        $this->assertTrue($hrefs->contains('/student/communication'));
        $this->loginAs('lecturer');
        $this->get('/student/communication')->assertForbidden();
        $this->assertNotContains('/student/communication', collect(app(AcademicNavigation::class)
            ->forUser(auth()->user()->fresh()))->pluck('href')->all());
    }

    /** The app's own words for an instant, so the assertion is about which post was chosen, not how it prints. */
    private function words(CarbonInterface $at): string
    {
        return $at->timezone(config('app.timezone'))->format('j M, H:i');
    }

    private function tunde(): User
    {
        return User::where('email', 'tunde@demo.example.test')->firstOrFail();
    }
}
