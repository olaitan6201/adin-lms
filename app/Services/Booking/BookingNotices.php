<?php

namespace App\Services\Booking;

use App\Enums\BookingAuditAction;
use App\Enums\BookingState;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\User;
use App\Services\Community\NoticeOutbox;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Tells the person on the other side of a booking what changed. Notice keys carry the approval family
 * prefix so a learner who muted approvals stops receiving them, and one key per booking per outcome
 * keeps a replayed request from filling the tray twice.
 */
final class BookingNotices
{
    public function __construct(private readonly NoticeOutbox $outbox) {}

    public function announce(Booking $booking, BookingAuditAction $action): void
    {
        $seat = $this->seat($booking);

        if ($seat === null) {
            return;
        }

        $heading = $this->heading($action, $seat['topic'], $seat['starts_at']);

        foreach ($this->audience($action, $seat) as $recipient) {
            $this->outbox->record(
                User::whereKey($recipient['user']),
                'approval:'.$booking->id.':'.$action->value,
                $heading.' '.$recipient['where'].': '.$recipient['href'],
            );
        }
    }

    /**
     * A taken-down slot leaves every learner still holding a seat with no meeting to attend, so each of
     * them is told once. Keyed on the booking and the outcome, a replay adds nothing to the tray.
     */
    public function withdrawn(BookingSlot $slot): void
    {
        $heading = $this->heading(BookingAuditAction::SlotWithdrawn, $slot->topic, $slot->starts_at);
        $holders = DB::table('bookings as b')
            ->join('students as st', 'st.id', '=', 'b.student_id')
            ->where('b.slot_id', $slot->id)
            ->whereNotNull('st.user_id')
            ->whereIn('b.state', [BookingState::Requested->value, BookingState::Confirmed->value])
            ->get(['b.id', 'st.user_id']);

        foreach ($holders as $holder) {
            $this->outbox->record(
                User::whereKey((string) $holder->user_id),
                'approval:'.$holder->id.':'.BookingAuditAction::SlotWithdrawn->value,
                $heading.' Open your bookings: '.route('student.bookings.index', absolute: false),
            );
        }
    }

    /**
     * The request waits on the lecturer; every answer comes back to the learner. A withdrawal is read by
     * both of them because either side may have caused it.
     *
     * @param  array{topic: string, starts_at: string, lecturer_user: string|null, student_user: string|null}  $seat
     * @return list<array{user: string, where: string, href: string}>
     */
    private function audience(BookingAuditAction $action, array $seat): array
    {
        $learner = ['user' => $seat['student_user'], 'where' => 'Open your bookings', 'href' => route('student.bookings.index', absolute: false)];
        $lecturer = ['user' => $seat['lecturer_user'], 'where' => 'Open your availability', 'href' => route('lecturer.availability.index', absolute: false)];

        $wanted = match ($action) {
            BookingAuditAction::Requested => [$lecturer],
            BookingAuditAction::Cancelled => [$learner, $lecturer],
            BookingAuditAction::Confirmed, BookingAuditAction::Declined, BookingAuditAction::Completed, BookingAuditAction::NoShow => [$learner],
            default => [],
        };

        return array_values(array_filter($wanted, fn (array $recipient): bool => $recipient['user'] !== null));
    }

    private function heading(BookingAuditAction $action, string $topic, string $startsAt): string
    {
        $when = CarbonImmutable::parse($startsAt)->timezone(config('app.timezone'))->format('D d M Y, H:i');
        $meeting = $topic.' on '.$when;

        return match ($action) {
            BookingAuditAction::Requested => 'New meeting request: '.$meeting,
            BookingAuditAction::Confirmed => 'Meeting confirmed: '.$meeting,
            BookingAuditAction::Declined => 'Meeting declined: '.$meeting.'. Offer another time.',
            BookingAuditAction::Cancelled => 'Meeting called off: '.$meeting,
            BookingAuditAction::Completed => 'Meeting recorded as completed: '.$meeting,
            BookingAuditAction::NoShow => 'Meeting marked as a no-show: '.$meeting,
            BookingAuditAction::SlotPublished => 'Availability published: '.$meeting,
            BookingAuditAction::SlotWithdrawn => 'Availability taken down: '.$meeting,
        };
    }

    /**
     * Who is on each end of this booking, read by primary key so the notice works inside the write
     * transaction without pulling a relation the caller never eager-loaded.
     *
     * @return array{topic: string, starts_at: string, lecturer_user: string|null, student_user: string|null}|null
     */
    private function seat(Booking $booking): ?array
    {
        $seat = DB::table('bookings as b')
            ->join('booking_slots as s', 's.id', '=', 'b.slot_id')
            ->leftJoin('lecturers as l', 'l.id', '=', 's.lecturer_id')
            ->leftJoin('students as st', 'st.id', '=', 'b.student_id')
            ->where('b.id', $booking->id)
            ->first([
                's.topic',
                's.starts_at',
                'l.user_id as lecturer_user',
                'st.user_id as student_user',
            ]);

        return $seat === null ? null : (array) $seat;
    }
}
