<?php

namespace App\Services\Booking;

use App\Enums\BookingAuditAction;
use App\Enums\BookingState;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Student;
use App\Models\User;
use App\Policies\BookingPolicy;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every write a booking desk makes: a learner files a request, a lecturer decides it, either side ends
 * it. Seats are counted under the slot's row lock so two learners reaching the last place at the same
 * moment cannot both be told they hold it.
 */
final class BookingWriter
{
    public function __construct(
        private readonly BookingAccess $access,
        private readonly BookingNotices $notices,
        private readonly BookingPolicy $policy,
    ) {}

    public function request(User $actor, BookingSlot $slot, ?string $purpose): Booking
    {
        $student = $this->access->studentFor($actor);
        abort_if($student === null, 403, 'This account has no student profile.');
        $this->policy->request($actor, $slot)->authorize();

        try {
            return $this->claim($actor, $student, $slot, $purpose);
        } catch (QueryException $collision) {
            return $this->replayed($student, $slot, $collision);
        }
    }

    public function decide(User $actor, Booking $booking, BookingState $state, ?string $note): Booking
    {
        return DB::transaction(function () use ($actor, $booking, $state, $note): Booking {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->findOrFail($booking->id);
            abort_unless($this->moves($actor, $locked, $state), 403, 'This request belongs to another learner or another lecturer.');
            abort_unless($locked->state->canTransitionTo($state), 409, $this->stalled($locked, $state));

            $locked->forceFill([
                'state' => $state,
                'decision_note' => $note ?? $locked->decision_note,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'cancelled_at' => $state === BookingState::Cancelled ? now() : $locked->cancelled_at,
            ])->save();

            $this->audit($actor, $locked, $this->actionFor($state));
            $this->notices->announce($locked, $this->actionFor($state));

            return $locked;
        }, 3);
    }

    /**
     * Reopen a seat the learner gave back, or refuse when someone already holds it. The slot row is
     * locked first so the seat count read below cannot be overtaken by a concurrent request.
     */
    private function claim(User $actor, Student $student, BookingSlot $slot, ?string $purpose): Booking
    {
        return DB::transaction(function () use ($actor, $student, $slot, $purpose): Booking {
            $locked = $this->lockSlot($slot->id);
            $mine = Booking::where('slot_id', $locked->id)->where('student_id', $student->id)->lockForUpdate()->first();

            if ($mine !== null) {
                return $this->reopen($actor, $mine, $purpose);
            }

            $this->reserveSeat($locked);

            $booking = Booking::forceCreate([
                'slot_id' => $locked->id,
                'student_id' => $student->id,
                'state' => BookingState::Requested,
                'purpose' => $purpose,
            ]);

            $this->audit($actor, $booking, BookingAuditAction::Requested);
            $this->notices->announce($booking, BookingAuditAction::Requested);

            return $booking;
        }, 3);
    }

    /** A withdrawn or started slot no longer has seats to offer, however many the count shows. */
    private function reserveSeat(BookingSlot $locked): void
    {
        abort_unless($locked->acceptsRequests(), 409, 'That time is no longer offered.');

        $taken = Booking::where('slot_id', $locked->id)->whereIn('state', [
            BookingState::Requested->value,
            BookingState::Confirmed->value,
        ])->count();

        if ($taken >= $locked->capacity) {
            $when = $locked->starts_at->timezone(config('app.timezone'))->format('D d M Y, H:i');

            throw ValidationException::withMessages([
                'slot' => "Every seat for {$locked->topic} on {$when} is taken. Choose another time.",
            ]);
        }
    }

    /**
     * A cancelled request returns to the queue against the same slot; a live one is left alone so a
     * double click cannot file a second seat or reset a decision the lecturer already made.
     */
    private function reopen(User $actor, Booking $booking, ?string $purpose): Booking
    {
        if ($booking->state === BookingState::Cancelled) {
            $booking->forceFill(['state' => BookingState::Requested, 'purpose' => $purpose, 'cancelled_at' => null])
                ->save();
            $this->audit($actor, $booking, BookingAuditAction::Requested);
            $this->notices->announce($booking, BookingAuditAction::Requested);

            return $booking;
        }

        throw ValidationException::withMessages([
            'slot' => 'You have already asked for that time. It is '.$booking->state->label().'.',
        ]);
    }

    /**
     * The unique seat index is the last line of defence when two writers pass the count at once. When it
     * fires, the learner's row exists and the request is a replay, so it answers with that row.
     */
    private function replayed(Student $student, BookingSlot $slot, QueryException $collision): Booking
    {
        $mine = Booking::where('slot_id', $slot->id)->where('student_id', $student->id)->first();

        if ($mine === null || ! str_contains($collision->getMessage(), 'bookings_slot_student_uq')) {
            throw $collision;
        }

        return $mine;
    }

    /**
     * SQLite takes no row lock, so the writer reserves the slot row with a no-op update before counting
     * seats. On PostgreSQL and MySQL the same read is covered by FOR UPDATE.
     */
    private function lockSlot(string $slotId): BookingSlot
    {
        if (DB::getDriverName() === 'sqlite') {
            BookingSlot::whereKey($slotId)->update(['capacity' => DB::raw('capacity')]);
        }

        return BookingSlot::lockForUpdate()->findOrFail($slotId);
    }

    private function actionFor(BookingState $state): BookingAuditAction
    {
        return match ($state) {
            BookingState::Confirmed => BookingAuditAction::Confirmed,
            BookingState::Declined => BookingAuditAction::Declined,
            BookingState::Cancelled => BookingAuditAction::Cancelled,
            BookingState::Completed => BookingAuditAction::Completed,
            BookingState::NoShow => BookingAuditAction::NoShow,
            BookingState::Requested => BookingAuditAction::Requested,
        };
    }

    /**
     * Who may drive this transition: only the learner the request belongs to withdraws it, and only the
     * lecturer whose slot it is accepts, declines or marks the outcome. The same policy the screens ask
     * is consulted here, so a direct request cannot take a route the desk never offered.
     */
    private function moves(User $actor, Booking $booking, BookingState $state): bool
    {
        if ($state === BookingState::Cancelled) {
            return $this->policy->cancel($actor, $booking) || $this->policy->decide($actor, $booking);
        }

        return $this->policy->decide($actor, $booking);
    }

    private function stalled(Booking $booking, BookingState $state): string
    {
        return 'A booking that is '.$booking->state->label().' cannot become '.$state->label().'.';
    }

    private function audit(User $actor, Booking $booking, BookingAuditAction $action): void
    {
        AuditLog::forceCreate([
            'actor_id' => $actor->id,
            'subject_key' => AuditLog::subject($booking),
            'action' => $action->value,
            'occurred_at' => now(),
            'details' => [
                'slot' => $booking->slot_id,
                'student' => $booking->student_id,
                'state' => $booking->state->value,
            ],
        ]);
    }
}
