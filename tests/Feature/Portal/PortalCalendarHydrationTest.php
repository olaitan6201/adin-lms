<?php

namespace Tests\Feature\Portal;

use App\Models\AcademicSession;
use App\Services\Portal\PortalHydration;
use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The calendar the published view leaves silent, which is the state a load has to answer without inventing a day.
 *
 * The view derives a session's and a term's window from the way the institution spelled its year, so a name it
 * cannot read publishes the identifiers and no dates. Those identifiers are what the whole delivery resolves a
 * term and a registration against, and the window is scheduling policy the institution may not have settled, so
 * the two are answered apart: the load writes no day the portal did not publish, erases no day an officer set, and
 * reports the rows it could not land instead of aborting the passes beneath them.
 */
final class PortalCalendarHydrationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    /**
     * A year the registers already hold: the window the desk gave it is the one its terms hang off, and the
     * silence above it changes nothing beneath it.
     */
    #[Test]
    public function a_session_published_without_a_window_keeps_the_dates_the_desk_set(): void
    {
        $opened = AcademicSession::factory()->create([
            'label' => '2026/2027', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31',
        ]);
        $this->calendar();
        PortalFeed::republish('academic_sessions', ['session_code' => '2026-2027'], ['starts_on' => null, 'ends_on' => null]);

        $ledger = $this->hydrate();

        $held = DB::table('academic_sessions')->where('label', '2026/2027')->sole();
        $this->assertSame((string) $opened->id, (string) $held->id, 'The load reads the label an officer opened rather than landing a second record for the year.');
        $this->assertSame('2026-01-01', (string) $held->starts_on);
        $this->assertSame('2026-12-31', (string) $held->ends_on);
        $this->assertSame(0, $ledger->totals()['updated'], 'A window the portal did not publish is no reason to rewrite the register above it.');
        $this->assertSame(2, DB::table('semesters')->where('session_id', $opened->id)->count(), 'The terms beneath it carry their own published windows.');
        $this->assertStringContainsString(
            'publishes no window for the session, so the dates these registers hold for it stand',
            $this->exceptionAbout($ledger, 'academic_sessions 2026-2027'),
        );
    }

    /**
     * A year nobody has opened: these columns hold no empty, so the session is not landed and the rows that would
     * hang off it are reported beside it — while the rest of the calendar still lands, because one silent row is
     * news about one row rather than a reason to stop the load.
     */
    #[Test]
    public function a_session_no_officer_has_opened_is_reported_alongside_the_rows_beneath_it(): void
    {
        $this->calendar();
        PortalFeed::republish('academic_sessions', ['session_code' => '2026-2027'], ['starts_on' => null, 'ends_on' => null]);

        $ledger = $this->hydrate();

        $this->assertSame(['2025/2026'], DB::table('academic_sessions')->orderBy('label')->pluck('label')->all());
        $this->assertSame(1, DB::table('semesters')->count(), 'The session that did publish a window keeps its terms.');
        $this->assertStringContainsString(
            'it is not landed and every row beneath it is reported beside it',
            $this->exceptionAbout($ledger, 'academic_sessions 2026-2027'),
        );
        $this->assertStringContainsString(
            'belongs to session 2026-2027, which the published sessions do not carry',
            $this->exceptionAbout($ledger, 'terms 2026-2027-2'),
        );
    }

    /**
     * A term the desk scheduled: the semester already holds the window the register runs on, and the load leaves
     * it there while still handing the term to everything below it.
     */
    #[Test]
    public function a_term_published_without_a_window_keeps_the_dates_the_desk_scheduled(): void
    {
        $this->calendar();
        $this->hydrate();
        $session = DB::table('academic_sessions')->where('label', '2026/2027')->value('id');
        $scheduled = DB::table('semesters')->where(['session_id' => $session, 'position' => 1])->sole();
        DB::table('semesters')->where('id', $scheduled->id)->update([
            'starts_on' => '2026-09-15', 'ends_on' => '2026-12-01', 'updated_at' => now(),
        ]);
        PortalFeed::republish('terms', ['term_code' => '2026-2027-1'], ['starts_on' => null, 'ends_on' => null]);

        $second = $this->hydrate();

        $held = DB::table('semesters')->where('id', $scheduled->id)->sole();
        $this->assertSame('2026-09-15', (string) $held->starts_on);
        $this->assertSame('2026-12-01', (string) $held->ends_on);
        $this->assertSame(0, $second->tables()['semesters']['updated'] ?? 0, 'A day the feed never saw is not a day to erase.');
        $this->assertStringContainsString(
            'publishes no window for the term, so the dates these registers hold for it stand',
            $this->exceptionAbout($second, 'terms 2026-2027-1'),
        );
    }

    /**
     * A term the registers have never held and the portal publishes no window for: these columns hold no empty,
     * so the semester is not landed and the row is reported beside the year that did arrive.
     */
    #[Test]
    public function a_term_no_register_holds_without_a_window_lands_no_semester(): void
    {
        $this->calendar();
        PortalFeed::republish('terms', ['term_code' => '2025-2026-1'], ['starts_on' => null, 'ends_on' => null]);

        $ledger = $this->hydrate();

        $this->assertSame(2, DB::table('semesters')->count());
        $year = DB::table('academic_sessions')->where('label', '2025/2026')->value('id');
        $this->assertNull(DB::table('semesters')->where(['session_id' => $year, 'position' => 1])->first());
        $this->assertStringContainsString(
            'publishes no window for the term, so it is not landed and every row beneath it is reported beside it',
            $this->exceptionAbout($ledger, 'terms 2025-2026-1'),
        );
    }

    /**
     * The calendar as the institution publishes it: two years, the first carrying two terms and the second one.
     */
    private function calendar(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('academic_sessions', [
            ['session_code' => '2026-2027', 'label' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31', 'status' => 'active'],
            ['session_code' => '2025-2026', 'label' => '2025/2026', 'starts_on' => '2025-09-01', 'ends_on' => '2026-07-31', 'status' => 'active'],
        ]);
        PortalFeed::insert('terms', [
            ['term_code' => '2026-2027-1', 'session_code' => '2026-2027', 'position' => 1, 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-15', 'status' => 'active'],
            ['term_code' => '2026-2027-2', 'session_code' => '2026-2027', 'position' => 2, 'starts_on' => '2027-01-10', 'ends_on' => '2027-05-30', 'status' => 'active'],
            ['term_code' => '2025-2026-1', 'session_code' => '2025-2026', 'position' => 1, 'starts_on' => '2025-09-01', 'ends_on' => '2025-12-15', 'status' => 'active'],
        ]);
    }

    private function hydrate(bool $writes = true): PortalHydrationLedger
    {
        return app(PortalHydration::class)->run($writes);
    }

    private function exceptionAbout(PortalHydrationLedger $ledger, string $subject): string
    {
        foreach ($ledger->exceptions() as $reason) {
            if (str_contains($reason, $subject)) {
                return $reason;
            }
        }

        $this->fail('No reported exception names '.$subject.'.');
    }
}
