<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\User;
use App\Services\Booking\BookingAccess;
use Illuminate\Auth\Access\Response;

/**
 * A learner may only reach a lecturer who teaches them, and may only see their own request. A lecturer
 * decides the bookings that sit on their own slots. Everything else is refused before a row is read.
 */
final class BookingPolicy
{
    public function __construct(private readonly BookingAccess $access) {}

    /** The learner's board: an account without a student profile has nothing to book. */
    public function browse(User $actor): bool
    {
        return $this->access->studentFor($actor) !== null;
    }

    /** The lecturer's availability desk: a staff account without a lecturer profile cannot publish. */
    public function publish(User $actor): bool
    {
        return $this->access->lecturerId($actor) !== null;
    }

    /** Only the staff member whose profile owns the slot may open, close or read its requests. */
    public function manageSlot(User $actor, BookingSlot $slot): bool
    {
        return $this->access->lecturerId($actor) !== null
            && $slot->lecturer_id === $this->access->lecturerId($actor);
    }

    /**
     * Whether this learner may file a request for this slot: it must still be offered, and the learner
     * must be registered on the scoped course or taught by the lecturer behind an open slot.
     */
    public function request(User $actor, BookingSlot $slot): Response
    {
        $student = $this->access->studentFor($actor);

        if ($student === null) {
            return Response::deny('This account has no student profile.');
        }

        if (! $slot->acceptsRequests()) {
            return Response::deny('This time is no longer offered.');
        }

        if (! $this->reachable($student->id, $slot)) {
            return Response::deny('You can only book time with a lecturer who teaches you.');
        }

        return Response::allow();
    }

    /** A booking is visible to the learner who filed it and to the lecturer who owns its slot. */
    public function show(User $actor, Booking $booking): bool
    {
        return $this->owns($actor, $booking) || $this->ownsSlot($actor, $booking);
    }

    /** Only the learner the request belongs to may withdraw it. */
    public function cancel(User $actor, Booking $booking): bool
    {
        return $this->owns($actor, $booking);
    }

    /** Only the lecturer whose slot it is may accept, decline, complete or mark a no-show. */
    public function decide(User $actor, Booking $booking): bool
    {
        return $this->ownsSlot($actor, $booking);
    }

    private function reachable(string $studentId, BookingSlot $slot): bool
    {
        if (! $this->access->enrolledOn($studentId, $slot->offering_id)) {
            return false;
        }

        return in_array($slot->lecturer_id, $this->access->reachableLecturerIds($studentId), true);
    }

    private function owns(User $actor, Booking $booking): bool
    {
        $student = $this->access->studentFor($actor);

        return $student !== null && $booking->student_id === $student->id;
    }

    private function ownsSlot(User $actor, Booking $booking): bool
    {
        $lecturerId = $this->access->lecturerId($actor);

        // Read the owner by primary key so the rule holds whether or not the caller eager-loaded the slot.
        return $lecturerId !== null && BookingSlot::whereKey($booking->slot_id)
            ->where('lecturer_id', $lecturerId)
            ->exists();
    }
}
