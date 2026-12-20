<?php

namespace Tests\Feature\Booking;

use Inertia\Testing\AssertableInertia as Page;

/**
 * The availability desk as the screen is read: the component the rail lands on, the door its own publish
 * form posts through, the privacy of a page that carries learner names, and the sentence each answer leaves
 * on the board. The sibling suite asserts these words as the session holds them; nothing here repeats that,
 * because a person reads a toast from the props the desk renders, not from the session behind it.
 */
final class LecturerAvailabilityScreenTest extends BookingDeskCase
{
    public function test_the_desk_a_lecturer_lands_on_names_itself_and_caches_nothing(): void
    {
        $this->loginAs('lecturer');

        $this->get('/lecturer/availability')
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertInertia(fn (Page $page) => $page->component('Lecturer/Availability')
                ->where('flash', null)
                ->where('desk.hrefs.publish', '/lecturer/availability')
                ->has('desk.slots', 0)
                ->where('desk.waiting', 0)
                ->where('desk.kept', 0));
    }

    public function test_the_board_reads_the_hold_it_made_and_says_it_only_once(): void
    {
        $this->loginAs('lecturer');
        $first = now()->addDays(2)->setTime(9, 0);

        $this->post('/lecturer/availability', $this->published([$first]))->assertRedirect();

        $this->get('/lecturer/availability')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Lecturer/Availability')
            ->where('flash', $this->stamp($first).' is on the board. Your learners can ask for it now.'));

        $again = $this->get('/lecturer/availability')->assertOk()->inertiaProps('flash');

        $this->assertNull($again, 'A toast the desk has read is shown again on every later visit.');
    }

    public function test_a_time_nobody_held_comes_off_the_board_without_naming_learners(): void
    {
        $this->loginAs('lecturer');
        $empty = $this->slot($this->teacher, ['topic' => 'Unclaimed clinic']);

        $this->post("/lecturer/availability/slots/$empty/withdraw")->assertRedirect();

        $this->get('/lecturer/availability')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Lecturer/Availability')
            ->where('flash', $this->stamp(now()->addDays(3)->setTime(10, 0)).' is off the board.'));
    }

    public function test_a_refused_publish_leaves_the_desk_with_no_claim_about_a_time(): void
    {
        $this->loginAs('lecturer');
        $clash = now()->addDays(3)->setTime(10, 0);
        $this->slot($this->teacher, ['starts_at' => $clash]);

        $this->post('/lecturer/availability', $this->published([$clash]))->assertSessionHasErrors('times');

        $this->get('/lecturer/availability')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Lecturer/Availability')
            ->where('flash', null));
    }
}
