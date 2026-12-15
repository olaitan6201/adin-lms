<?php

namespace Tests\Feature\Booking;

use App\Enums\BookingState;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The lecturer's own availability desk: the times they put on the board, the asks waiting on an answer, and
 * the record of how the meetings they kept ended. A slot uuid is never enough to act on it, so ownership is
 * asserted against a second lecturer's rows as carefully as the learner's board is.
 */
final class LecturerAvailabilityTest extends BookingDeskCase
{
    public function test_the_desk_lists_this_lecturers_times_and_the_asks_waiting_on_them_alone(): void
    {
        $this->loginAs('lecturer');
        $mine = $this->slot($this->teacher, ['topic' => 'Thesis clinic', 'capacity' => 3]);
        $held = $this->ask($mine, $this->studentId('ada'));
        $this->ask($mine, $this->studentId('tunde'), BookingState::Confirmed);
        $this->slot($this->stranger, ['topic' => 'Somebody else\'s office hour']);

        $desk = $this->data('/lecturer/availability')['desk'];

        $this->assertSame([$mine], $this->ids($desk['slots']));
        $this->assertSame([$held], $this->ids($desk['requests']));
        $this->assertSame(1, $desk['waiting']);
        $this->assertSame(3, $desk['slots'][0]['capacity']);
        $this->assertSame(2, $desk['slots'][0]['seatsTaken']);
        $this->assertSame(1, $desk['slots'][0]['seatsFree']);
        $this->assertSame('open', $desk['slots'][0]['state']);
        $this->assertSame("/lecturer/availability/slots/$mine/withdraw", $desk['slots'][0]['withdrawUrl']);
        $this->assertNull($desk['slots'][0]['lecturer'], 'The desk does not name its own owner on every card.');
        $this->assertNull($desk['slots'][0]['requestUrl']);
        $this->assertSame('Ada Demo · DEMO/26/ADA', $desk['requests'][0]['student']);
        $this->assertSame("/lecturer/availability/bookings/$held/decide", $desk['requests'][0]['decideUrl']);
        $this->assertNull($desk['requests'][0]['cancelUrl'], 'A staff member never gives back another learner\'s seat.');
        $this->assertSame('/lecturer/availability/courses', $desk['lookups']['courses']);
    }

    public function test_a_time_that_has_begun_leaves_the_waiting_queue_and_is_kept_on_the_meetings_tab(): void
    {
        $this->loginAs('lecturer');
        $past = $this->slot($this->teacher, ['topic' => 'Yesterday\'s clinic', 'starts_at' => now()->subHours(2), 'ends_at' => now()->subHour()]);
        $kept = $this->ask($past, $this->studentId('ada'), BookingState::Confirmed);
        $ahead = $this->slot($this->teacher, ['topic' => 'Tomorrow\'s clinic', 'starts_at' => now()->addDay()->setTime(9, 0)]);
        $waiting = $this->ask($ahead, $this->studentId('tunde'));

        $desk = $this->data('/lecturer/availability')['desk'];

        $this->assertSame([$waiting], $this->ids($desk['requests']), 'An answer awaited on a time already gone is not a queue item.');
        $this->assertSame([$kept], $this->ids($desk['agenda']));
        $this->assertSame(1, $desk['kept']);
        $this->assertSame('Confirmed', $desk['agenda'][0]['label']);
        $this->assertSame("/lecturer/availability/bookings/$kept/decide", $desk['agenda'][0]['decideUrl'], 'The outcome of a held meeting is still recorded.');
        $this->assertContains($past, $this->ids($desk['slots']));
        $this->assertSame('past', $this->row('/lecturer/availability', 'desk.slots', $past)['state']);
    }

    public function test_publishing_puts_every_chosen_time_on_the_board_and_leaves_a_trail(): void
    {
        $this->loginAs('lecturer');
        $first = now()->addDays(2)->setTime(9, 0);
        $second = now()->addDays(4)->setTime(15, 30);

        $this->post('/lecturer/availability', $this->published([$first, $second]))
            ->assertRedirect()
            ->assertSessionHas('status', '2 times are on the board from '.$this->stamp($first).'. Your learners can ask for them now.');

        $rows = DB::table('booking_slots')->where('lecturer_id', $this->teacher)->orderBy('starts_at')->get();
        $this->assertCount(2, $rows);
        $this->assertSame('Draft surgery', $rows[0]->topic);
        $this->assertSame($this->csc101, $rows[0]->offering_id);
        $this->assertSame(45, (int) $rows[0]->duration_minutes);
        $this->assertSame($this->stamp($first), $this->stamp($rows[0]->starts_at));
        $this->assertSame($this->stamp($second), $this->stamp($rows[1]->starts_at));
        $this->assertSame($this->stamp($second->copy()->addMinutes(45)), $this->stamp($rows[1]->ends_at), 'A slot ends where its advertised length says it does.');
        $this->assertSame(4, (int) $rows[1]->capacity);
        $this->assertNotNull($rows[0]->brief);
        $this->trail('booking.slot_published', "booking_slots:{$rows[0]->id}");
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'booking.slot_published')->count());
    }

    public function test_an_already_offered_time_is_refused_with_the_time_to_fix(): void
    {
        $this->loginAs('lecturer');
        $clash = now()->addDays(3)->setTime(10, 0);
        $this->slot($this->teacher, ['starts_at' => $clash]);

        $this->post('/lecturer/availability', $this->published([$clash, now()->addDays(9)->setTime(11, 0)]))
            ->assertSessionHasErrors('times', 'You already offer '.$this->stamp($clash).'. Choose another time.');

        $this->assertSame(1, DB::table('booking_slots')->where('lecturer_id', $this->teacher)->count(), 'A partly clashing batch opens nothing.');
    }

    public function test_a_time_is_refused_before_it_is_written_when_it_has_already_begun(): void
    {
        $this->loginAs('lecturer');

        $this->post('/lecturer/availability', $this->published([now()->subHour()]))
            ->assertSessionHasErrors('times', 'Time 1 has already begun. Choose a time in the future.');
        $this->assertSame(0, DB::table('booking_slots')->count());
    }

    public function test_a_time_cannot_be_scoped_to_a_course_the_lecturer_does_not_teach(): void
    {
        $this->loginAs('lecturer');
        $strangerCourse = $this->courseNobodyTeaches('OUTSIDE-2026-1');

        $this->post('/lecturer/availability', $this->published([now()->addDays(3)->setTime(10, 0)], ['offering' => $strangerCourse]))
            ->assertForbidden();
        $this->assertSame(0, DB::table('booking_slots')->count());
    }

    public function test_taking_a_time_down_frees_every_seat_and_tells_each_learner_who_was_holding_one(): void
    {
        $this->loginAs('lecturer');
        $gone = (string) Student::factory()->create()->id;
        $slot = $this->slot($this->teacher, ['topic' => 'Cancelled clinic', 'capacity' => 3]);
        $waiting = $this->ask($slot, $this->studentId('ada'));
        $kept = $this->ask($slot, $this->studentId('tunde'), BookingState::Confirmed);
        $refused = $this->ask($slot, $gone, BookingState::Declined);

        $this->post("/lecturer/availability/slots/$slot/withdraw")
            ->assertRedirect()
            ->assertSessionHas('status', $this->stamp(now()->addDays(3)->setTime(10, 0)).' is off the board. 2 learners were told and their seats are free again.');

        $this->assertNotNull(DB::table('booking_slots')->value('withdrawn_at'));
        $this->assertSame(1, $this->noticeCount($this->userId('ada'), "approval:$waiting:booking.slot_withdrawn"));
        $this->assertSame(1, $this->noticeCount($this->userId('tunde'), "approval:$kept:booking.slot_withdrawn"));
        $this->assertSame(
            0,
            $this->noticeCount((string) DB::table('students')->where('id', $gone)->value('user_id'), "approval:$refused:booking.slot_withdrawn"),
            'A learner whose ask was refused has no seat to be freed from.',
        );
        $this->assertSame('closed', $this->row('/lecturer/availability', 'desk.slots', $slot)['state']);
        $this->trail('booking.slot_withdrawn', "booking_slots:$slot");

        $this->post("/lecturer/availability/slots/$slot/withdraw")->assertRedirect();
        $this->assertSame(1, $this->noticeCount($this->userId('ada'), "approval:$waiting:booking.slot_withdrawn"), 'A second take-down tells nobody twice.');
    }

    public function test_the_lecturer_answers_a_request_and_the_answer_is_recorded_and_audited(): void
    {
        $this->loginAs('lecturer');
        $slot = $this->slot($this->teacher, ['topic' => 'Chapter clinic']);
        $booking = $this->ask($slot, $this->studentId('ada'));

        $this->post("/lecturer/availability/bookings/$booking/decide", ['state' => 'confirmed', 'note' => 'Bring the draft by Thursday.'])
            ->assertRedirect()
            ->assertSessionHas('status', $this->stamp(now()->addDays(3)->setTime(10, 0)).' with Ada Demo is now Confirmed.');

        $row = DB::table('bookings')->first();
        $this->assertSame('confirmed', $row->state);
        $this->assertSame('Bring the draft by Thursday.', $row->decision_note);
        $this->assertSame($this->userId('lecturer'), $row->decided_by);
        $this->assertNotNull($row->decided_at);
        $this->assertSame($this->userId('lecturer'), $this->trail('booking.confirmed', "bookings:$booking")['actor_id']);
        $this->assertSame(1, $this->noticeCount($this->userId('ada'), "approval:$booking:booking.confirmed"));

        $desk = $this->data('/lecturer/availability')['desk'];
        $this->assertSame([], $desk['requests']);
        $this->assertSame([$booking], $this->ids($desk['agenda']));
        $this->assertSame('Demo Lecturer', $desk['agenda'][0]['decidedBy'], 'The desk names the staff member who answered.');
    }

    public function test_a_declined_ask_gives_its_seat_back_and_can_never_be_reopened(): void
    {
        $this->loginAs('lecturer');
        $slot = $this->slot($this->teacher, ['topic' => 'Refused clinic']);
        $booking = $this->ask($slot, $this->studentId('ada'));
        $this->post("/lecturer/availability/bookings/$booking/decide", ['state' => 'declined'])->assertRedirect();

        $this->assertSame('declined', DB::table('bookings')->value('state'));

        $this->loginAs('ada');
        $this->assertSame([$slot], $this->ids($this->data('/student/bookings')['board']['slots']), 'A refused ask gives its seat straight back to the board.');

        $this->loginAs('lecturer');
        $this->post("/lecturer/availability/bookings/$booking/decide", ['state' => 'confirmed'])
            ->assertStatus(409, 'A booking that is Declined cannot become Confirmed.');
    }

    public function test_a_held_meeting_is_recorded_as_completed_or_as_a_no_show(): void
    {
        $this->loginAs('lecturer');
        $past = $this->slot($this->teacher, [
            'topic' => 'Missed clinic', 'starts_at' => now()->subHours(3), 'ends_at' => now()->subHours(2),
        ]);
        $noShow = $this->ask($past, $this->studentId('ada'), BookingState::Confirmed);
        $done = $this->ask($past, $this->studentId('tunde'), BookingState::Confirmed);

        $this->post("/lecturer/availability/bookings/$noShow/decide", ['state' => 'no_show', 'note' => 'Nobody joined the room.'])
            ->assertRedirect()
            ->assertSessionHas('status', $this->stamp(now()->subHours(3)).' with Ada Demo is now No show.');
        $this->post("/lecturer/availability/bookings/$done/decide", ['state' => 'completed'])->assertRedirect();

        $this->assertSame('no_show', DB::table('bookings')->where('id', $noShow)->value('state'));
        $this->assertSame('Nobody joined the room.', DB::table('bookings')->where('id', $noShow)->value('decision_note'));
        $this->assertSame('completed', DB::table('bookings')->where('id', $done)->value('state'));
        $this->assertSame(1, $this->noticeCount($this->userId('ada'), "approval:$noShow:booking.no_show"));
        $this->trail('booking.completed', "bookings:$done");

        $desk = $this->data('/lecturer/availability')['desk'];
        $this->assertSame(0, $desk['kept'], 'Only an accepted meeting is still being kept.');
        $this->assertSame(['No show', 'Completed'], array_column($desk['agenda'], 'label'));
    }

    public function test_an_answer_the_desk_never_offers_is_refused_before_a_row_is_read(): void
    {
        $this->loginAs('lecturer');
        $booking = $this->ask($this->slot($this->teacher), $this->studentId('ada'));

        $this->post("/lecturer/availability/bookings/$booking/decide", ['state' => 'cancelled'])
            ->assertSessionHasErrors('state');
        $this->post("/lecturer/availability/bookings/$booking/decide", ['state' => 'requested'])
            ->assertSessionHasErrors('state');
        $this->assertSame('requested', DB::table('bookings')->value('state'));
    }

    public function test_a_lecturer_cannot_answer_a_request_sitting_on_another_lecturers_time(): void
    {
        $this->loginAs('lecturer');
        $booking = $this->ask(
            $this->slot($this->stranger, ['starts_at' => now()->addDays(3)->setTime(10, 0)]),
            $this->studentId('ada'),
        );

        $this->post("/lecturer/availability/bookings/$booking/decide", ['state' => 'confirmed'])->assertForbidden();
        $this->post("/lecturer/availability/slots/$this->stranger/withdraw")->assertNotFound();
        $this->assertSame('requested', DB::table('bookings')->value('state'));
        $this->assertNull(DB::table('booking_slots')->where('lecturer_id', $this->stranger)->value('withdrawn_at'));
    }

    public function test_the_course_picker_names_only_the_courses_this_lecturer_teaches(): void
    {
        $this->loginAs('lecturer');
        $outside = $this->courseNobodyTeaches('FOREIGN-2026-1');
        DB::table('offerings')->where('id', $this->nextTerm)->update(['external_offering_id' => 'DEMO-CSC101-SEM2']);

        $choices = array_column($this->get('/lecturer/availability/courses?q=csc')->assertOk()->json('options'), 'value');
        $this->assertContains($this->csc101, $choices);
        $this->assertContains($this->nextTerm, $choices, 'A draft offering the lecturer is allocated to is still theirs to scope a time to.');
        $this->assertNotContains($outside, $choices, 'A course outside every allocation stays out of the picker.');
        $this->get('/lecturer/availability/courses?q=102')->assertOk()->assertJsonPath('options.0.value', $this->csc102);
        $this->get('/lecturer/availability/courses?q=c')->assertOk()->assertJsonPath('options', []);
    }

    public function test_an_account_without_a_lecturer_profile_never_reaches_the_desk(): void
    {
        $this->loginAs('ada');
        $booking = $this->ask($this->slot($this->teacher), $this->studentId('ada'));

        $this->get('/lecturer/availability')->assertForbidden();
        $this->get('/lecturer/availability/courses?q=csc')->assertForbidden();
        $this->post('/lecturer/availability', $this->published([now()->addDays(3)->setTime(10, 0)]))->assertForbidden();
        $this->post("/lecturer/availability/bookings/$booking/decide", ['state' => 'confirmed'])->assertForbidden();
    }

    public function test_a_guest_is_turned_away_from_every_booking_door(): void
    {
        $this->get('/lecturer/availability')->assertRedirect('/login');
        $this->get('/student/bookings')->assertRedirect('/login');
        $this->post('/student/bookings', ['slot' => $this->slot($this->teacher)])->assertRedirect('/login');
    }

    /**
     * A course outside every teaching allocation, so a slot scoped to it belongs to nobody's register.
     * It stays draft because a published offering must carry an approval in this schema.
     */
    private function courseNobodyTeaches(string $externalId): string
    {
        return $this->record('offerings', [
            'curriculum_course_id' => DB::table('curriculum_courses')->value('id'),
            'semester_id' => DB::table('semesters')->value('id'),
            'external_offering_id' => $externalId,
            'section' => 'B',
            'status' => 'draft',
        ]);
    }

    /**
     * @param  list<CarbonImmutable|Carbon>  $starts
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function published(array $starts, array $overrides = []): array
    {
        return array_merge([
            'topic' => 'Draft surgery',
            'brief' => 'We will read one section at a time.',
            'offering' => $this->csc101,
            'times' => array_map(
                fn ($at): array => ['date' => $at->format('Y-m-d'), 'start' => $at->format('H:i')],
                $starts,
            ),
            'duration' => 45,
            'capacity' => 4,
        ], $overrides);
    }
}
