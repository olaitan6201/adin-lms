<?php

namespace App\Services\Booking;

use App\Enums\BookingState;
use App\Http\Resources\Booking\BookingResource;
use App\Http\Resources\Booking\BookingSlotResource;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\User;
use App\Services\Learning\Conferencing\ClassroomMeeting;
use Illuminate\Support\Collection;

/**
 * The lecturer's own availability desk: the times they published, how many seats each still has, and the
 * requests waiting on an answer. Scoped to their profile by lecturer id, so no other staff member's
 * register can be reached through a hand-written slot uuid.
 */
final class AvailabilityDesk
{
    private const SLOT_LIMIT = 40;

    private const REQUEST_LIMIT = 120;

    private const AGENDA_LIMIT = 60;

    /** The answers a lecturer still reads from the desk: an accepted meeting and how a past one ended. */
    private const AGENDA = [
        BookingState::Confirmed,
        BookingState::Completed,
        BookingState::NoShow,
    ];

    public function __construct(
        private readonly BookingAccess $access,
        private readonly ClassroomMeeting $meetings,
    ) {}

    /** @return array<string, mixed> */
    public function build(User $actor): array
    {
        $lecturerId = $this->access->lecturerId($actor);
        abort_if($lecturerId === null, 403, 'This account has no lecturer profile.');

        $requests = $this->requests($lecturerId);
        $agenda = $this->agenda($lecturerId);

        return [
            'slots' => $this->slots($lecturerId),
            'requests' => $requests,
            'waiting' => count($requests),
            'agenda' => $agenda,
            'kept' => count(array_filter($agenda, fn (array $row): bool => $row['state'] === BookingState::Confirmed->value)),
            'lookups' => ['courses' => route('lecturer.availability.courses', absolute: false)],
            'hrefs' => ['publish' => route('lecturer.availability.store', absolute: false)],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function slots(string $lecturerId): array
    {
        return BookingSlot::with(['offering.curriculumCourse.course'])
            ->withCount('seats')
            ->where('lecturer_id', $lecturerId)
            ->where('starts_at', '>', now()->subWeek())
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit(self::SLOT_LIMIT)
            ->get()
            ->map(fn (BookingSlot $slot): array => (new BookingSlotResource(
                $slot,
                true,
                $this->meetings->view($slot->meeting_provider, $slot->meeting_url),
            ))->resolve())
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function requests(string $lecturerId): array
    {
        return Booking::with([
            'slot.offering.curriculumCourse.course',
            'slot.lecturer.user',
            'student.user',
            'decidedBy',
        ])
            ->where('state', BookingState::Requested)
            ->whereIn('slot_id', $this->openSlots($lecturerId))
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(self::REQUEST_LIMIT)
            ->get()
            ->map(fn (Booking $booking): array => (new BookingResource(
                $booking,
                true,
                $this->meetings->view($booking->slot->meeting_provider, $booking->slot->meeting_url),
            ))->resolve())
            ->values()
            ->all();
    }

    /**
     * The meetings the lecturer is keeping: the ones they accepted, and how the recent ones ended. Read
     * against the slot so the list runs in meeting order — a request queue sorted by arrival would bury
     * tomorrow's accepted time under last week's.
     *
     * @return list<array<string, mixed>>
     */
    private function agenda(string $lecturerId): array
    {
        return Booking::with([
            'slot.offering.curriculumCourse.course',
            'slot.lecturer.user',
            'student.user',
            'decidedBy',
        ])
            ->join('booking_slots as s', 's.id', '=', 'bookings.slot_id')
            ->whereIn('bookings.state', array_map(fn (BookingState $state): string => $state->value, self::AGENDA))
            ->where('s.lecturer_id', $lecturerId)
            ->whereNull('s.withdrawn_at')
            ->where('s.starts_at', '>', now()->subWeek())
            ->orderBy('s.starts_at')
            ->orderBy('bookings.id')
            ->limit(self::AGENDA_LIMIT)
            ->get(['bookings.*'])
            ->map(fn (Booking $booking): array => (new BookingResource(
                $booking,
                true,
                $this->meetings->view($booking->slot->meeting_provider, $booking->slot->meeting_url),
            ))->resolve())
            ->values()
            ->all();
    }

    /**
     * The slots a decision is still possible on: the lecturer's own, not yet begun and not taken down.
     * Read as an id list so the request query stays on the booking index.
     *
     * @return Collection<int, string>
     */
    private function openSlots(string $lecturerId): Collection
    {
        return BookingSlot::query()
            ->where('lecturer_id', $lecturerId)
            ->whereNull('withdrawn_at')
            ->where('starts_at', '>', now())
            ->pluck('id');
    }
}
