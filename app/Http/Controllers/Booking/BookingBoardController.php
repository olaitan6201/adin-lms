<?php

namespace App\Http\Controllers\Booking;

use App\Enums\BookingState;
use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\FileBookingRequest;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Services\Booking\BookingWriter;
use App\Services\Booking\SlotBoard;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The learner's side of booking: the board of times they may still ask for, the ask itself, and giving a
 * seat back. Which of these a learner may reach is answered by the policy the writer uses, so a hand-made
 * request for another student's slot is refused at the row rather than by a hidden button.
 */
final class BookingBoardController extends Controller
{
    public function index(Request $request, SlotBoard $board): Response
    {
        return Inertia::render('Student/Bookings', [
            'board' => $board->build($request->user(), $this->lecturerFilter($request)),
            'flash' => $request->session()->get('status'),
        ]);
    }

    public function store(FileBookingRequest $request, BookingWriter $writer): RedirectResponse
    {
        $slot = BookingSlot::findOrFail((string) $request->validated('slot'));
        $booking = $writer->request($request->user(), $slot, $request->validated('purpose'));

        return back()->with('status', $this->filed($booking));
    }

    public function cancel(Request $request, Booking $booking, BookingWriter $writer): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('cancel', $booking);
        $released = $writer->decide($request->user(), $booking, BookingState::Cancelled, null);

        return back()->with('status', $this->released($released));
    }

    /**
     * A hand-written `?lecturer=` value reaches a uuid column, so it is settled as a uuid here before the
     * board queries it. The board still revalidates that the learner may reach that name.
     */
    private function lecturerFilter(Request $request): ?string
    {
        $wanted = trim((string) $request->query('lecturer'));

        if ($wanted === '') {
            return null;
        }

        abort_unless(Str::isUuid($wanted), 404, 'That lecturer has no time you can book.');

        return $wanted;
    }

    /**
     * A request that replayed against a slot the learner already holds comes back as the live row, so the
     * desk says what the row is rather than claiming a second ask was made.
     */
    private function filed(Booking $booking): string
    {
        $booking->loadMissing('slot');
        $when = $this->when($booking->slot->starts_at);

        if ($booking->state !== BookingState::Requested) {
            return 'You already asked for '.$when.'. It is '.$booking->state->label().'.';
        }

        return 'Your ask for '.$when.' is with the lecturer. The seat is held until they answer.';
    }

    private function released(Booking $booking): string
    {
        $booking->loadMissing('slot');

        return 'You have given back '.$this->when($booking->slot->starts_at).'. Another learner can take that seat.';
    }

    private function when(CarbonImmutable $at): string
    {
        return $at->timezone(config('app.timezone'))->format('D d M Y, H:i');
    }
}
