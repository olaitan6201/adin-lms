<?php

namespace Tests\Feature\Booking;

use App\Enums\BookingState;
use Illuminate\Support\Facades\DB;

/**
 * The learner's side of booking: which times the board is allowed to show, what filing an ask does to a
 * seat, and giving the seat back again. Every exclusion here is a separate row on the board so a test can
 * say which rule removed it rather than counting a list.
 */
final class StudentBookingTest extends BookingDeskCase
{
    public function test_the_board_offers_only_the_times_this_learner_may_still_reach(): void
    {
        $this->loginAs('ada');
        $open = $this->slot($this->teacher, ['topic' => 'Open office hour']);
        $free = $this->slot($this->teacher, [
            'topic' => 'No course attached', 'offering_id' => null, 'starts_at' => now()->addDays(6)->setTime(9, 0),
        ]);
        $full = $this->slot($this->teacher, ['topic' => 'Every seat taken', 'starts_at' => now()->addDays(7)->setTime(9, 0)]);
        $this->ask($full, $this->studentId('tunde'));
        $this->slot($this->teacher, [
            'topic' => 'Taken down', 'starts_at' => now()->addDays(8)->setTime(9, 0), 'withdrawn_at' => now(),
        ]);
        $this->slot($this->teacher, ['topic' => 'Already begun', 'starts_at' => now()->subDay()->setTime(9, 0)]);
        $this->slot($this->teacher, ['topic' => 'Another cohort', 'offering_id' => $this->nextTerm, 'starts_at' => now()->addDays(9)->setTime(9, 0)]);
        $this->slot($this->stranger, ['topic' => 'A lecturer outside her courses', 'starts_at' => now()->addDays(10)->setTime(9, 0)]);

        $board = $this->data('/student/bookings')['board'];

        $this->assertSame([$open, $free], $this->ids($board['slots']));
        $this->assertSame('Open office hour', $board['slots'][0]['topic']);
        $this->assertSame('Demo Lecturer', $board['slots'][0]['lecturer']);
        $this->assertSame('DEMO-CSC101', $board['slots'][0]['course']);
        $this->assertSame('open', $board['slots'][0]['state']);
        $this->assertSame(1, $board['slots'][0]['seatsFree']);
        $this->assertSame('/student/bookings', $board['slots'][0]['requestUrl']);
        $this->assertNull($board['slots'][0]['withdrawUrl'], 'A learner is never offered another staff member\'s register.');
        $this->assertNull($board['filter']['lecturer']);
        $this->assertSame('/student/bookings/lecturers', $board['lookups']['lecturers']);
        $this->assertSame('/calendar', $board['hrefs']['calendar']);
    }

    public function test_the_board_lists_the_asks_this_learner_already_holds(): void
    {
        $this->loginAs('ada');
        $mine = $this->slot($this->teacher, ['topic' => 'Draft review', 'starts_at' => now()->addDays(4)->setTime(11, 0)]);
        $held = $this->ask($mine, $this->studentId('ada'), BookingState::Confirmed, ['decision_note' => 'Come after your second chapter.']);
        $this->ask($this->slot($this->teacher, [
            'topic' => 'Somewhere else entirely', 'offering_id' => $this->csc102, 'starts_at' => now()->addDays(12)->setTime(9, 0),
        ]), $this->studentId('tunde'));

        $board = $this->data('/student/bookings')['board'];

        $this->assertSame([$held], $this->ids($board['bookings']));
        $row = $board['bookings'][0];
        $this->assertSame('Confirmed', $row['label']);
        $this->assertSame('emerald', $row['tone']);
        $this->assertTrue($row['holdsSeat']);
        $this->assertSame('Come after your second chapter.', $row['decisionNote']);
        $this->assertNull($row['student'], 'A learner reads their own name from the desk they are on.');
        $this->assertNull($row['decideUrl']);
        $this->assertSame("/student/bookings/$held/cancel", $row['cancelUrl']);
        $this->assertNotContains($mine, $this->ids($board['slots']), 'A time whose only seat this ask holds is off the board, not offered again.');
    }

    public function test_the_board_narrows_to_one_lecturer_the_learner_may_reach(): void
    {
        $this->loginAs('ada');
        $hers = $this->slot($this->teacher, ['topic' => 'Open office hour']);
        $this->slot($this->teacher, ['topic' => 'Another cohort', 'offering_id' => $this->nextTerm, 'starts_at' => now()->addDays(9)->setTime(9, 0)]);
        $this->slot($this->stranger, ['topic' => 'Outside her courses', 'starts_at' => now()->addDays(10)->setTime(9, 0)]);

        $board = $this->data("/student/bookings?lecturer=$this->teacher")['board'];

        $this->assertSame([$hers], $this->ids($board['slots']));
        $this->assertSame($this->teacher, $board['filter']['lecturer']);
        $this->assertSame('Demo Lecturer', $board['filter']['label']);
    }

    public function test_a_lecturer_written_into_the_address_is_answered_as_missing_not_as_a_list(): void
    {
        $this->loginAs('ada');
        $this->slot($this->teacher);

        $this->get('/student/bookings?lecturer=not-a-uuid')->assertNotFound();
        $this->get("/student/bookings?lecturer=$this->stranger")->assertNotFound();
        $this->get('/student/bookings')->assertOk();
    }

    public function test_an_asking_learner_holds_a_seat_and_leaves_the_lecturer_a_notice(): void
    {
        $this->loginAs('ada');
        $slot = $this->slot($this->teacher, ['topic' => 'Method clinic']);

        $this->post('/student/bookings', ['slot' => $slot, 'purpose' => 'Which method fits my question?'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Your ask for '.now()->addDays(3)->setTime(10, 0)->timezone(config('app.timezone'))->format('D d M Y, H:i').' is with the lecturer. The seat is held until they answer.');

        $booking = DB::table('bookings')->where('slot_id', $slot)->where('student_id', $this->studentId('ada'))->first();
        $this->assertNotNull($booking);
        $this->assertSame('requested', $booking->state);
        $this->assertSame('Which method fits my question?', $booking->purpose);
        $this->assertSame($this->userId('ada'), $this->trail('booking.requested', "bookings:$booking->id")['actor_id']);
        $this->assertSame(1, $this->noticeCount($this->userId('lecturer'), "approval:$booking->id:booking.requested"));
        $this->assertNotContains($slot, $this->ids($this->data('/student/bookings')['board']['slots']), 'The seat she just took is no longer offered back to her.');
    }

    public function test_the_last_seat_is_given_once_however_many_learners_reach_it(): void
    {
        $slot = $this->slot($this->teacher, ['topic' => 'One seat only']);
        $this->loginAs('ada');
        $this->post('/student/bookings', ['slot' => $slot])->assertRedirect();

        $this->loginAs('tunde');
        $this->post('/student/bookings', ['slot' => $slot])
            ->assertSessionHasErrors('slot', 'Every seat for One seat only on '.now()->addDays(3)->setTime(10, 0)->timezone(config('app.timezone'))->format('D d M Y, H:i').' is taken. Choose another time.');

        $this->assertSame(1, DB::table('bookings')->where('slot_id', $slot)->count());
    }

    public function test_asking_twice_for_the_same_time_answers_with_the_first_ask(): void
    {
        $this->loginAs('ada');
        $slot = $this->slot($this->teacher);
        $this->post('/student/bookings', ['slot' => $slot, 'purpose' => 'First ask'])->assertRedirect();

        $this->post('/student/bookings', ['slot' => $slot, 'purpose' => 'Second ask'])
            ->assertSessionHasErrors('slot', 'You have already asked for that time. It is Requested.');

        $this->assertSame(1, DB::table('bookings')->where('slot_id', $slot)->count());
        $this->assertSame('First ask', DB::table('bookings')->where('slot_id', $slot)->value('purpose'));
    }

    public function test_giving_a_seat_back_frees_it_and_asking_again_reopens_the_same_row(): void
    {
        $this->loginAs('ada');
        $slot = $this->slot($this->teacher, ['topic' => 'Reopenable clinic']);
        $this->post('/student/bookings', ['slot' => $slot])->assertRedirect();
        $first = (string) DB::table('bookings')->where('slot_id', $slot)->value('id');

        $this->post("/student/bookings/$first/cancel")
            ->assertRedirect()
            ->assertSessionHas('status', 'You have given back '.now()->addDays(3)->setTime(10, 0)->timezone(config('app.timezone'))->format('D d M Y, H:i').'. Another learner can take that seat.');
        $this->assertSame('cancelled', DB::table('bookings')->value('state'));
        $this->assertSame('open', $this->row('/student/bookings', 'board.slots', $slot)['state']);

        $this->post('/student/bookings', ['slot' => $slot, 'purpose' => 'Changed my mind'])->assertRedirect();
        $again = DB::table('bookings')->where('slot_id', $slot)->first();

        $this->assertSame($first, $again->id, 'The ask reopens the row it left rather than writing a second history.');
        $this->assertSame('requested', $again->state);
        $this->assertNull($again->cancelled_at);
        $this->assertSame(1, DB::table('bookings')->where('slot_id', $slot)->count());
    }

    public function test_a_learner_cannot_ask_for_a_time_beyond_the_staff_who_teach_her(): void
    {
        $this->loginAs('ada');
        $slot = $this->slot($this->stranger, ['starts_at' => now()->addDays(3)->setTime(15, 0)]);

        $this->post('/student/bookings', ['slot' => $slot])->assertForbidden();
        $this->assertSame(0, DB::table('bookings')->count());
    }

    public function test_an_ask_is_refused_for_a_time_that_is_no_longer_offered(): void
    {
        $this->loginAs('ada');
        $closed = $this->slot($this->teacher, [
            'topic' => 'Withdrawn', 'starts_at' => now()->addDays(3)->setTime(10, 0), 'withdrawn_at' => now(),
        ]);
        $begun = $this->slot($this->teacher, ['topic' => 'Begun', 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);

        $this->post('/student/bookings', ['slot' => $closed])->assertForbidden();
        $this->post('/student/bookings', ['slot' => $begun])->assertForbidden();
    }

    public function test_the_lecturer_picker_names_only_staff_with_a_seat_this_learner_can_take(): void
    {
        $this->loginAs('ada');
        $slot = $this->slot($this->teacher, ['topic' => 'Pickable time']);
        $full = $this->slot($this->teacher, ['topic' => 'Full time', 'starts_at' => now()->addDays(5)->setTime(9, 0)]);
        $this->ask($full, $this->studentId('tunde'));

        $this->get('/student/bookings/lecturers?q=demo')->assertOk()->assertJsonPath('options.0.label', 'Demo Lecturer');
        $this->get('/student/bookings/lecturers?q=de')->assertOk()->assertJsonCount(1, 'options');
        $this->assertStringEndsWith('/student/bookings/lecturers', $this->data('/student/bookings')['board']['lookups']['lecturers']);

        DB::table('booking_slots')->where('id', $slot)->update(['withdrawn_at' => now()]);
        $this->loginAs('ada');
        $this->get('/student/bookings/lecturers?q=demo')->assertOk()->assertJsonPath('options', []);
    }

    public function test_a_query_too_short_to_be_a_name_answers_with_nothing(): void
    {
        $this->loginAs('ada');
        $this->slot($this->teacher);

        $this->get('/student/bookings/lecturers?q=d')->assertOk()->assertJsonPath('options', []);
        $this->get('/student/bookings/lecturers')->assertOk()->assertJsonPath('options', []);
    }

    public function test_an_accepted_meeting_is_a_date_on_the_calendar_and_an_unanswered_ask_is_not(): void
    {
        $this->loginAs('ada');
        $held = $this->slot($this->teacher, ['topic' => 'Awaiting an answer', 'starts_at' => now()->addDays(5)->setTime(9, 0)]);
        $kept = $this->slot($this->teacher, [
            'topic' => 'Statistics surgery', 'offering_id' => $this->csc102, 'starts_at' => now()->addDays(6)->setTime(14, 30),
        ]);
        $this->ask($held, $this->studentId('ada'));
        $accepted = $this->ask($kept, $this->studentId('ada'), BookingState::Confirmed);

        $events = $this->data('/calendar')['events'];
        $row = collect($events)->firstWhere('id', $accepted);

        $this->assertNotNull($row, 'An accepted meeting is a date the learner keeps.');
        $this->assertSame('Booking', $row['kind']);
        $this->assertSame('Statistics surgery', $row['title']);
        $this->assertSame('DEMO-CSC102', $row['course']);
        $this->assertSame('Demo Lecturer', $row['owner']);
        $this->assertSame(now()->addDays(6)->setTime(14, 30)->timezone(config('app.timezone'))->format('Y-m-d'), $row['date']);
        $this->assertNotContains($held, array_column($events, 'id'), 'A date nobody agreed to is not a commitment.');
    }

    public function test_a_declined_or_given_back_meeting_is_not_a_date_on_the_calendar(): void
    {
        $this->loginAs('ada');
        foreach ([BookingState::Declined, BookingState::Cancelled, BookingState::Completed] as $index => $state) {
            $this->ask(
                $this->slot($this->teacher, ['topic' => $state->label().' meeting', 'starts_at' => now()->addDays(7 + $index)->setTime(9, 0)]),
                $this->studentId('ada'),
                $state,
            );
        }

        $titles = array_column($this->data('/calendar')['events'], 'title');

        $this->assertNotContains('Declined meeting', $titles);
        $this->assertNotContains('Cancelled meeting', $titles);
        $this->assertNotContains('Completed meeting', $titles, 'The desk keeps the meetings still to attend.');
    }

    public function test_a_meeting_on_a_time_taken_down_leaves_the_calendar(): void
    {
        $this->loginAs('ada');
        $slot = $this->slot($this->teacher, ['topic' => 'Withdrawn meeting', 'starts_at' => now()->addDays(6)->setTime(9, 0)]);
        $this->ask($slot, $this->studentId('ada'), BookingState::Confirmed);

        DB::table('booking_slots')->where('id', $slot)->update(['withdrawn_at' => now()]);
        $titles = array_column($this->data('/calendar')['events'], 'title');

        $this->assertNotContains('Withdrawn meeting', $titles);
    }

    public function test_an_account_without_a_student_profile_never_reaches_the_board(): void
    {
        $this->loginAs('lecturer');

        $this->get('/student/bookings')->assertForbidden();
        $this->post('/student/bookings', ['slot' => $this->slot($this->stranger)])->assertForbidden();
        $this->get('/student/bookings/lecturers?q=demo')->assertForbidden();
    }
}
