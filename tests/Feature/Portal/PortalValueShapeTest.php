<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalHydration;
use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * What the walk does with a row whose value cannot reach the column it names.
 *
 * The portal publishes every column as text and the engine the suite runs on keeps whatever it is handed, so a
 * session that opens "whenever the term feels like it" would be stored, read back as a date and answer every later
 * date question with a guess; a term at position "first" would be keyed at 0 beside its real siblings, a unit
 * weighted "three" would be summed into a credit load the institution never published, and a mode outside the two
 * the register keeps would be blamed on the sound category written beside it. Each case here reports the row and
 * leaves the register alone, beside a well-formed neighbour so the guard is seen to stop one record rather than the
 * load.
 */
final class PortalValueShapeTest extends TestCase
{
    use BuildsPortalCatalogue;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_session_span_the_portal_wrote_as_prose_is_reported_rather_than_placed(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('academic_sessions', [
            ['session_code' => '2026-2027', 'label' => '2026/2027', 'starts_on' => 'whenever the term feels like it', 'ends_on' => '2027-07-31', 'status' => 'active'],
            ['session_code' => '2025-2026', 'label' => '2025/2026', 'starts_on' => '2025-09-01', 'ends_on' => '2026-07-31', 'status' => 'active'],
        ]);

        $ledger = $this->hydrate();

        $this->assertSame(1, DB::table('academic_sessions')->count());
        $this->assertSame('2025/2026', DB::table('academic_sessions')->sole()->label);
        $this->assertStringContainsString(
            'academic_sessions 2026-2027: the portal publishes whenever the term feels like it where starts_on should hold a date.',
            $this->reason($ledger, 'starts_on'),
        );
    }

    #[Test]
    public function a_day_the_calendar_does_not_have_is_reported_rather_than_kept_as_text(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('academic_sessions', [
            ['session_code' => '2026-2027', 'label' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2026-02-30', 'status' => 'active'],
        ]);

        $ledger = $this->hydrate();

        $this->assertSame(0, DB::table('academic_sessions')->count());
        $this->assertStringContainsString(
            'academic_sessions 2026-2027: the portal publishes 2026-02-30 where ends_on should hold a date.',
            $this->reason($ledger, 'ends_on'),
        );
    }

    #[Test]
    public function a_position_the_portal_wrote_as_text_stops_its_semester_rather_than_the_load(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('academic_sessions', [
            ['session_code' => '2026-2027', 'label' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31', 'status' => 'active'],
        ]);
        PortalFeed::insert('terms', [
            ['term_code' => '2026-2027-1', 'session_code' => '2026-2027', 'position' => '1', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-15', 'status' => 'active'],
            ['term_code' => '2026-2027-2', 'session_code' => '2026-2027', 'position' => 'first', 'starts_on' => '2027-01-10', 'ends_on' => '2027-05-30', 'status' => 'active'],
        ]);

        $ledger = $this->hydrate();

        // The term that reads as a position lands; the one that reads as prose is named and left out, so the
        // session never gains a semester at position 0 beside the real first term.
        $this->assertSame(1, DB::table('semesters')->count());
        $this->assertSame(1, DB::table('semesters')->sole()->position);
        $this->assertStringContainsString(
            'terms 2026-2027-2: the portal publishes first where position should hold a whole number.',
            $this->reason($ledger, 'position'),
        );
    }

    #[Test]
    public function a_plan_term_the_portal_wrote_as_text_keeps_its_course_off_the_timetable(): void
    {
        $this->publishApproved();
        $this->requireUnit('CSC120', semester: 'second');

        $ledger = $this->publish();

        // A plan is read in term order, so a unit landed at position 0 beside the real first-term courses tells an
        // officer the institution scheduled a term it never published. The unit itself is a sound record and stays.
        $this->assertSame(4, DB::table('curriculum_courses')->count());
        $this->assertSame(1, DB::table('courses')->where('code', 'CSC120')->count());
        $this->assertStringContainsString(
            'the portal publishes second where semester_position should hold a whole number.',
            $this->reason($ledger, 'semester_position'),
        );
    }

    #[Test]
    public function units_the_plan_wrote_as_prose_are_reported_rather_than_summed(): void
    {
        $this->publishApproved();
        $this->requireUnit('CSC130', units: 'three');

        $ledger = $this->publish();

        // The placement is the credit load of a year read as a number, and one engine rejects prose where another
        // keeps it as text; either way the plan would carry a weighting nobody published.
        $this->assertSame(4, DB::table('curriculum_courses')->count());
        $this->assertSame(1, DB::table('courses')->where('code', 'CSC130')->count());
        $this->assertStringContainsString(
            'the portal publishes three where credit_units should hold an amount of units.',
            $this->reason($ledger, 'credit_units'),
        );
    }

    #[Test]
    public function a_mode_the_registers_do_not_keep_names_the_column_that_missed(): void
    {
        $this->publishApproved();
        $this->requireUnit('CSC140', mode: 'team');

        $ledger = $this->publish();

        // The category beside it is sound, so a report that blames the category sends an officer to the wrong
        // register: the row is left out either way, and only the mode is what the plan wrote wrongly.
        $this->assertSame(4, DB::table('curriculum_courses')->count());
        $this->assertSame(1, DB::table('courses')->where('code', 'CSC140')->count());
        $this->assertSame(
            ['programme_requirements BSC-100-CSC140: the plan requires it as team, which is not a mode these registers hold.'],
            $this->refusalsFor($ledger, 'BSC-100-CSC140'),
        );
    }

    private function hydrate(): PortalHydrationLedger
    {
        return app(PortalHydration::class)->run(true);
    }

    /**
     * A unit these registers have never seen, required by the BSC plan under whatever shape the case is about. The
     * course row is sound on its own, so only the value under test can be what stops the placement.
     */
    private function requireUnit(string $code, string|int $semester = 1, string $units = '3.00000000', string $mode = 'individual'): void
    {
        PortalFeed::insert('courses', [
            ['course_code' => $code, 'title' => 'Unit '.$code, 'owning_department_code' => 'CSC', 'credit_units' => '3.00000000', 'level_code' => '100', 'level_of_study' => 'undergraduate', 'status' => 'active'],
        ]);
        PortalFeed::insert('programme_requirements', [
            $this->requirement('BSC-100-'.$code, course: $code, units: $units, semester: $semester, mode: $mode),
        ]);
    }

    /** The one reported reason naming this column, so a test reads the sentence an officer would. */
    private function reason(PortalHydrationLedger $ledger, string $column): string
    {
        foreach ($ledger->exceptions() as $reason) {
            if (str_contains($reason, $column)) {
                return $reason;
            }
        }

        $this->fail('No reported exception names '.$column.'.');
    }
}
