<?php

namespace Tests\Feature;

use App\Models\AcademicSession;
use App\Models\Semester;
use App\Services\Academics\AcademicPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Which session the shared period names, and therefore which term every desk headers with.
 *
 * The reader used to take the newest start date on the calendar, which was harmless while the demo campus held
 * one session and became visible the moment a published calendar listed next session ahead of its start. These
 * cases hold the rule the header depends on: the session actually running, and the nearest one when nothing is.
 */
final class AcademicPeriodSessionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_session_that_has_not_started_yet_does_not_take_the_label(): void
    {
        $running = $this->publishesSession('2026/27', '2026-09-01', '2027-07-31');
        $this->publishesTerm($running, 1, '2026-09-01', '2026-12-31');
        $this->publishesTerm($running, 2, '2027-01-05', '2027-05-31');

        $next = $this->publishesSession('2027/2028', '2027-09-01', '2028-08-31');
        $this->publishesTerm($next, 1, '2027-09-01', '2027-12-31');

        $period = app(AcademicPeriod::class)->current();

        $this->assertSame('2026/27', $period['year']);
        $this->assertSame($running->id, $period['session_id']);
    }

    #[Test]
    public function the_term_running_today_is_the_one_named_for_the_session(): void
    {
        $running = $this->publishesSession('2026/27', '2026-09-01', '2027-07-31');
        $this->publishesTerm($running, 1, '2026-09-01', now()->toDateString());
        $this->publishesTerm($running, 2, now()->addDays(30)->toDateString(), '2027-05-31');

        $period = app(AcademicPeriod::class)->current();

        $this->assertSame(1, $period['position']);
        $this->assertSame('First Semester', $period['semester']);
    }

    #[Test]
    public function a_calendar_of_future_sessions_names_the_nearest_one(): void
    {
        $later = $this->publishesSession('2028/2029', '2028-09-01', '2029-08-31');
        $this->publishesTerm($later, 1, '2028-09-01', '2028-12-31');

        $nearest = $this->publishesSession('2027/2028', '2027-09-01', '2028-08-31');
        $this->publishesTerm($nearest, 1, '2027-09-01', '2027-12-31');

        $period = app(AcademicPeriod::class)->current();

        $this->assertSame('2027/2028', $period['year']);
        $this->assertSame($nearest->id, $period['session_id']);
    }

    #[Test]
    public function a_second_label_for_the_same_year_does_not_rename_the_period(): void
    {
        $local = $this->publishesSession('2026/27', '2026-09-01', '2027-07-31');
        $this->publishesTerm($local, 1, '2026-09-01', '2026-12-31');

        $feed = $this->publishesSession('2026/2027', '2026-09-01', '2027-08-31');
        $this->publishesTerm($feed, 1, '2026-09-01', '2026-12-31');

        $period = app(AcademicPeriod::class)->current();

        $this->assertSame('2026/27', $period['year']);
        $this->assertSame($local->id, $period['session_id']);
    }

    private function publishesSession(string $label, string $starts, string $ends): AcademicSession
    {
        return AcademicSession::factory()->create([
            'label' => $label, 'starts_on' => $starts, 'ends_on' => $ends,
        ]);
    }

    private function publishesTerm(AcademicSession $session, int $position, string $starts, string $ends): Semester
    {
        return Semester::factory()->create([
            'session_id' => $session->id, 'position' => $position, 'starts_on' => $starts, 'ends_on' => $ends,
        ]);
    }
}
