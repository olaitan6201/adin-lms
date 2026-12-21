<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalHydration;
use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * What the walk does with a row whose value cannot reach the column it names.
 *
 * The portal publishes every column as text and the engine the suite runs on keeps whatever it is handed, so a
 * session that opens "whenever the term feels like it" would be stored, read back as a date and answer every later
 * date question with a guess; a term at position "first" would be keyed at 0 beside its real siblings. Each case
 * here reports the row and leaves the register alone, beside a well-formed neighbour so the guard is seen to stop
 * one record rather than the load.
 */
final class PortalValueShapeTest extends TestCase
{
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

    private function hydrate(): PortalHydrationLedger
    {
        return app(PortalHydration::class)->run(true);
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
