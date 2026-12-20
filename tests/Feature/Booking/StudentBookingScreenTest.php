<?php

namespace Tests\Feature\Booking;

use Inertia\Testing\AssertableInertia as Page;

/**
 * The learner's board as a screen rather than as a query result: the component it renders under, the door its
 * own ask form posts through, the privacy of a page naming who asked for what, and the sentence a filed or
 * given-back seat leaves on it. The sibling suite pins the seat arithmetic and the exclusion rules; nothing
 * here repeats them, because the toast a person reads arrives as a rendered prop.
 */
final class StudentBookingScreenTest extends BookingDeskCase
{
    public function test_the_board_a_learner_lands_on_names_itself_and_caches_nothing(): void
    {
        $this->loginAs('ada');
        $this->slot($this->teacher);

        $this->get('/student/bookings')
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertInertia(fn (Page $page) => $page->component('Student/Bookings')
                ->where('flash', null)
                ->where('board.hrefs.book', '/student/bookings')
                ->where('board.filter.lecturer', null)
                ->where('board.filter.label', null));
    }

    public function test_the_board_says_the_seat_is_held_and_says_it_only_once(): void
    {
        $this->loginAs('ada');
        $slot = $this->slot($this->teacher);

        $this->post('/student/bookings', ['slot' => $slot, 'purpose' => 'Read my outline'])->assertRedirect();

        $this->get('/student/bookings')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Student/Bookings')
            ->where('flash', 'Your ask for '.$this->stamp(now()->addDays(3)->setTime(10, 0)).' is with the lecturer. The seat is held until they answer.'));

        $again = $this->get('/student/bookings')->assertOk()->inertiaProps('flash');

        $this->assertNull($again, 'A toast the board has read is shown again on every later visit.');
    }

    public function test_a_seat_given_back_is_reported_on_the_board_that_offers_it_again(): void
    {
        $this->loginAs('ada');
        $slot = $this->slot($this->teacher, ['topic' => 'Clinic she leaves']);
        $booking = $this->ask($slot, $this->studentId('ada'));

        $this->post("/student/bookings/$booking/cancel")->assertRedirect();

        $this->get('/student/bookings')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Student/Bookings')
            ->where('flash', 'You have given back '.$this->stamp(now()->addDays(3)->setTime(10, 0)).'. Another learner can take that seat.'));
    }

    public function test_an_ask_the_board_refuses_leaves_no_hold_to_be_read(): void
    {
        $this->loginAs('ada');
        $full = $this->slot($this->teacher, ['topic' => 'One seat only']);
        $this->ask($full, $this->studentId('tunde'));

        $this->post('/student/bookings', ['slot' => $full])->assertSessionHasErrors('slot');

        $this->get('/student/bookings')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Student/Bookings')
            ->where('flash', null));
    }
}
