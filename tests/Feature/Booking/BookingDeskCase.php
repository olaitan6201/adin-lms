<?php

namespace Tests\Feature\Booking;

use App\Enums\BookingState;
use App\Models\Lecturer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Insights\InsightCase;

/**
 * The fixture both booking desks are read against: the demo lecturer who teaches Ada and Tunde, a second
 * member of staff who teaches nothing they are registered on, and writers that put a time on the board
 * without every test repeating the eleven columns a slot carries.
 */
abstract class BookingDeskCase extends InsightCase
{
    protected string $teacher;

    protected string $stranger;

    protected string $csc101;

    protected string $csc102;

    protected string $nextTerm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teacher = (string) DB::table('lecturers')->where('staff_number', 'DEMO-L1')->value('id');
        $this->stranger = (string) Lecturer::factory()->create()->id;
        $this->csc101 = $this->externalOffering('DEMO-CSC101-2026-1');
        $this->csc102 = $this->externalOffering('DEMO-CSC102-2026-1');
        $this->nextTerm = $this->externalOffering('DEMO-CSC101-2026-2');
    }

    /**
     * One published time. Every column a test is not asserting on takes the same default: a half hour
     * against CSC101 with a single seat.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function slot(string $lecturerId, array $overrides = []): string
    {
        $starts = $overrides['starts_at'] ?? now()->addDays(3)->setTime(10, 0);

        return $this->record('booking_slots', array_merge([
            'lecturer_id' => $lecturerId,
            'offering_id' => $this->csc101,
            'topic' => 'Thesis clinic',
            'brief' => 'Bring the chapter you have written.',
            'starts_at' => $starts,
            'ends_at' => $starts->copy()->addMinutes(30),
            'duration_minutes' => 30,
            'capacity' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    /**
     * One learner's row against a time, written straight to the table so a test can set up a state the
     * desk would take several posts to reach.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function ask(string $slotId, string $studentId, BookingState $state = BookingState::Requested, array $overrides = []): string
    {
        return $this->record('bookings', array_merge([
            'slot_id' => $slotId,
            'student_id' => $studentId,
            'state' => $state->value,
            'purpose' => 'Feedback on my draft',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    /**
     * One publish form: every time chosen against CSC101, forty-five minutes long, four seats each.
     *
     * @param  list<CarbonImmutable|Carbon>  $starts
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function published(array $starts, array $overrides = []): array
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

    /**
     * One row of a list as the page received it, addressed by the prop path the desk publishes it under.
     *
     * @return array<string, mixed>
     */
    protected function row(string $path, string $prop, string $id): array
    {
        $found = collect(Arr::get($this->data($path), $prop))->firstWhere('id', $id);

        $this->assertIsArray($found, "The $prop list has no row $id.");

        return $found;
    }

    /** @param  list<array<string, mixed>>  $rows */
    protected function ids(array $rows): array
    {
        return array_values(array_column($rows, 'id'));
    }

    /** The words the desks write a date in, so a test pins the sentence a person actually reads. */
    protected function stamp(mixed $at): string
    {
        return CarbonImmutable::parse((string) $at)
            ->timezone(config('app.timezone'))
            ->format('D d M Y, H:i');
    }

    protected function studentId(string $login): string
    {
        return (string) DB::table('students')->where('user_id', $this->userId($login))->value('id');
    }

    protected function userId(string $login): string
    {
        return (string) DB::table('users')->where('email', "$login@demo.example.test")->value('id');
    }

    /** @return array<string, mixed> */
    protected function trail(string $action, string $subject): array
    {
        $row = DB::table('audit_logs')->where('action', $action)->where('subject_key', $subject)->first();

        $this->assertNotNull($row, "No $action entry for $subject in the trail.");

        return (array) $row;
    }

    protected function noticeCount(string $recipientId, string $key): int
    {
        return DB::table('notifications')
            ->where('recipient_id', $recipientId)
            ->where('event_key', $key)
            ->count();
    }

    protected function externalOffering(string $externalId): string
    {
        return (string) DB::table('offerings')->where('external_offering_id', $externalId)->value('id');
    }
}
