<?php

namespace App\Services\Booking;

use App\Http\Resources\Booking\BookingResource;
use App\Http\Resources\Booking\BookingSlotResource;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\User;
use App\Services\Learning\Conferencing\ClassroomMeeting;
use Illuminate\Support\Facades\DB;

/**
 * What a learner sees when they go looking for a lecturer's time: the open slots they are entitled to
 * reach, and the requests they have already filed. Both lists are bounded; nothing here reads the whole
 * booking table, and a slot whose seats are full is filtered in SQL rather than dropped after the fetch.
 */
final class SlotBoard
{
    private const SLOT_LIMIT = 60;

    private const BOOKING_LIMIT = 50;

    public function __construct(
        private readonly BookingAccess $access,
        private readonly ClassroomMeeting $meetings,
    ) {}

    /** @return array<string, mixed> */
    public function build(User $actor, ?string $lecturerId = null): array
    {
        $student = $this->access->studentFor($actor);
        abort_if($student === null, 403, 'This account has no student profile.');

        $reachable = $this->access->reachableLecturerIds($student->id);
        $offerings = $this->access->enrolledOfferingIds($student->id);

        return [
            'slots' => $this->offered($reachable, $offerings, $lecturerId),
            'bookings' => $this->mine($student->id),
            'filter' => [
                'lecturer' => $lecturerId,
                'label' => $this->lecturerLabel($lecturerId, $reachable),
            ],
            'lookups' => ['lecturers' => route('student.bookings.lecturers', absolute: false)],
            'hrefs' => [
                'book' => route('student.bookings.store', absolute: false),
                'calendar' => route('insights.calendar', absolute: false),
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function offered(array $lecturerIds, array $offeringIds, ?string $lecturerId): array
    {
        return BookingSlot::query()
            ->offered($lecturerIds, $offeringIds)
            ->when($lecturerId !== null, fn ($query) => $query->where('lecturer_id', $lecturerId))
            ->with(['lecturer.user', 'offering.curriculumCourse.course'])
            ->withCount('seats')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit(self::SLOT_LIMIT)
            ->get()
            ->map(fn (BookingSlot $slot): array => (new BookingSlotResource(
                $slot,
                false,
                $this->meetings->view($slot->meeting_provider, $slot->meeting_url),
                route('student.bookings.store', absolute: false),
            ))->resolve())
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function mine(string $studentId): array
    {
        return Booking::with([
            'slot.lecturer.user',
            'slot.offering.curriculumCourse.course',
            'student.user',
            'decidedBy',
        ])
            ->where('student_id', $studentId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::BOOKING_LIMIT)
            ->get()
            ->map(fn (Booking $booking): array => (new BookingResource(
                $booking,
                false,
                $this->meetings->view($booking->slot->meeting_provider, $booking->slot->meeting_url),
            ))->resolve())
            ->values()
            ->all();
    }

    /** The chosen reference is revalidated here, so a hand-written id answers 404 rather than a list. */
    private function lecturerLabel(?string $lecturerId, array $reachable): ?string
    {
        if ($lecturerId === null) {
            return null;
        }

        $name = DB::table('lecturers')
            ->join('users', 'users.id', '=', 'lecturers.user_id')
            ->where('lecturers.id', $lecturerId)
            ->whereIn('lecturers.id', $reachable)
            ->value('users.full_name');

        abort_if($name === null, 404, 'That lecturer has no time you can book.');

        return (string) $name;
    }
}
