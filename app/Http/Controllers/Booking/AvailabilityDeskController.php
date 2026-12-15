<?php

namespace App\Http\Controllers\Booking;

use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\DecideBookingRequest;
use App\Http\Requests\Booking\PublishSlotsRequest;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Policies\BookingPolicy;
use App\Services\Booking\AvailabilityDesk;
use App\Services\Booking\BookingWriter;
use App\Services\Booking\SlotPublisher;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The lecturer's own availability desk: put times on the board, take one back down, answer the requests
 * sitting on them. Slot ownership is settled by the policy here before a row is touched, and the writer
 * settles it again under the row lock.
 */
final class AvailabilityDeskController extends Controller
{
    public function index(Request $request, AvailabilityDesk $desk): Response
    {
        return Inertia::render('Lecturer/Availability', [
            'desk' => $desk->build($request->user()),
            'flash' => $request->session()->get('status'),
        ]);
    }

    public function store(PublishSlotsRequest $request, SlotPublisher $publisher): RedirectResponse
    {
        $slots = $publisher->publish($request->user(), $request->payload());

        return back()->with('status', $this->published($slots));
    }

    public function withdraw(Request $request, BookingSlot $slot, SlotPublisher $publisher): RedirectResponse
    {
        $this->authoriseSlot($request, $slot);
        $held = $slot->seats()->count();
        $publisher->withdraw($request->user(), $slot);

        return back()->with('status', $this->withdrawn($slot, $held));
    }

    public function decide(
        DecideBookingRequest $request,
        Booking $booking,
        BookingWriter $writer,
    ): RedirectResponse {
        $outcome = $request->outcome();
        $answered = $writer->decide($request->user(), $booking, $outcome, $request->validated('note'));

        return back()->with('status', $this->answered($answered));
    }

    /** A slot is managed by the staff member whose lecturer profile owns it, never by a uuid alone. */
    private function authoriseSlot(Request $request, BookingSlot $slot): void
    {
        abort_unless(app(BookingPolicy::class)->manageSlot($request->user(), $slot), 403, 'That time is not yours to take down.');
    }

    /** @param  list<BookingSlot>  $slots */
    private function published(array $slots): string
    {
        $first = $this->when($slots[0]->starts_at);
        $count = count($slots);

        if ($count === 1) {
            return $first.' is on the board. Your learners can ask for it now.';
        }

        return $count.' '.Str::plural('time', $count).' are on the board from '.$first.'. Your learners can ask for them now.';
    }

    /**
     * The learners holding a seat are told by the publisher, so the desk only has to say how many places
     * came back and that nobody is left waiting on a time that no longer exists.
     */
    private function withdrawn(BookingSlot $slot, int $held): string
    {
        if ($held === 0) {
            return $this->when($slot->starts_at).' is off the board.';
        }

        return $this->when($slot->starts_at).' is off the board. '.$held.' '
            .Str::plural('learner', $held).' were told and their seats are free again.';
    }

    /** Names the meeting the answer belongs to, so the toast matches the card the lecturer just worked on. */
    private function answered(Booking $booking): string
    {
        $booking->loadMissing(['slot', 'student.user']);
        $who = trim((string) $booking->student?->user?->full_name) ?: 'that learner';
        $when = $this->when($booking->slot->starts_at);

        return $when.' with '.$who.' is now '.$booking->state->label().'.';
    }

    private function when(CarbonImmutable $at): string
    {
        return $at->timezone(config('app.timezone'))->format('D d M Y, H:i');
    }
}
