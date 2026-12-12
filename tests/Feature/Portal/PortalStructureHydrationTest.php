<?php

namespace Tests\Feature\Portal;

use App\Enums\PortalFeedAuditAction;
use App\Models\AcademicSession;
use App\Models\AuditLog;
use App\Services\Portal\PortalHydration;
use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PortalFeed;
use Tests\TestCase;

final class PortalStructureHydrationTest extends TestCase
{
    use RefreshDatabase;

    private bool $published = false;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function it_places_the_institution_above_the_programme(): void
    {
        $ledger = $this->publish();

        $this->assertSame('Faculty of Computing', DB::table('faculties')->where('code', 'FOC')->value('name'));
        $this->assertSame('Business Studies', DB::table('departments')->where('code', 'BUS')->value('name'));
        $this->assertSame('2026/2027', DB::table('academic_sessions')->where('label', '2026/2027')->value('label'));
        $this->assertSame(3, DB::table('semesters')->count());
        $this->assertSame('2026 Full-time', DB::table('entry_cohorts')->where('code', 'FT-2026')->value('label'));

        $faculty = DB::table('faculties')->where('code', 'FOC')->value('id');
        $this->assertSame($faculty, DB::table('departments')->where('code', 'CSC')->value('faculty_id'));
        $this->assertSame(10, $ledger->totals()['created']);
    }

    #[Test]
    public function a_replay_writes_nothing_and_leaves_the_trail_alone(): void
    {
        $this->publish();
        $after = AuditLog::where('subject_key', PortalHydrationLedger::SUBJECT)->count();
        $this->assertGreaterThan(0, $after);

        $second = $this->publish();

        $this->assertSame(0, $second->totals()['created']);
        $this->assertSame(0, $second->totals()['updated']);
        $this->assertSame(0, $second->totals()['refused']);
        $this->assertSame($after, AuditLog::where('subject_key', PortalHydrationLedger::SUBJECT)->count());
    }

    /**
     * The register spells the academic year the way the institution does, so a session an officer opened on
     * the desk for that year is the record the load fills rather than a neighbour it duplicates.
     */
    #[Test]
    public function a_session_the_desk_opened_under_the_institutional_label_is_the_one_the_load_fills(): void
    {
        $opened = AcademicSession::factory()->create([
            'label' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30',
        ]);

        $ledger = $this->publish();

        $this->assertSame(1, DB::table('academic_sessions')->where('label', '2026/2027')->count());
        $this->assertSame((string) $opened->id, DB::table('academic_sessions')->where('label', '2026/2027')->value('id'));
        $this->assertSame('2027-07-31', (string) DB::table('academic_sessions')->where('id', $opened->id)->value('ends_on'));
        $this->assertSame((string) $opened->id, DB::table('semesters')->where('position', 2)->value('session_id'));
        $this->assertSame(1, $ledger->tables()['academic_sessions']['updated']);
    }

    #[Test]
    public function a_name_the_portal_corrects_lands_with_an_entry_on_the_record(): void
    {
        $this->publish();
        DB::table('faculties')->where('code', 'FOC')->update(['name' => 'Computing']);

        $ledger = $this->publish();

        $this->assertSame('Faculty of Computing', DB::table('faculties')->where('code', 'FOC')->value('name'));
        $this->assertSame(1, $ledger->totals()['updated']);

        $entry = AuditLog::where('action', PortalFeedAuditAction::Corrected->value)->sole();
        $this->assertSame(AuditLog::key('faculties', DB::table('faculties')->where('code', 'FOC')->value('id')), $entry->subject_key);
    }

    #[Test]
    public function a_row_the_portal_has_archived_is_reported_rather_than_written(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('faculties', [
            ['faculty_code' => 'FBA', 'name' => 'Business', 'status' => 'archived'],
        ]);

        $ledger = $this->hydrate();

        $this->assertSame(0, DB::table('faculties')->count());
        $this->assertSame(1, $ledger->totals()['refused']);
        $this->assertStringContainsString('marks it archived', $ledger->exceptions()[0]);
    }

    #[Test]
    public function a_department_the_portal_would_re_parent_keeps_its_place(): void
    {
        $this->publish();
        $other = DB::table('faculties')->where('code', 'FBA')->value('id');
        DB::table('departments')->where('code', 'CSC')->update(['faculty_id' => $other]);

        $ledger = $this->publish();

        $this->assertSame($other, DB::table('departments')->where('code', 'CSC')->value('faculty_id'));
        $this->assertStringContainsString('would move its faculty_id', $this->exceptionAbout($ledger, 'departments CSC'));
    }

    #[Test]
    public function a_reference_the_feed_has_not_published_is_the_portal_problem_to_fix(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('departments', [
            ['department_code' => 'LAW', 'faculty_code' => 'FFA', 'name' => 'Law', 'status' => 'active'],
        ]);

        $ledger = $this->hydrate();

        $this->assertSame(0, DB::table('departments')->count());
        $this->assertStringContainsString('names faculties FFA, which the feed has not placed', $ledger->exceptions()[0]);
    }

    #[Test]
    public function a_dry_run_previews_the_load_it_could_not_have_shown(): void
    {
        PortalFeed::boot();
        $this->rows();

        $preview = $this->hydrate(writes: false);

        $this->assertSame(0, DB::table('faculties')->count());
        $this->assertSame(0, AuditLog::where('subject_key', PortalHydrationLedger::SUBJECT)->count());

        // Two sessions each opening at position 1: a preview that collapsed them into one record would
        // report a load it could not have produced, which is the whole point of a dry run.
        $this->assertSame(3, $preview->tables()['semesters']['created']);

        $loaded = $this->hydrate();

        $this->assertSame($loaded->tables(), $preview->tables());
        $this->assertSame($loaded->totals(), $preview->totals());
    }

    #[Test]
    public function the_feed_leaves_a_record_it_did_not_place_alongside_its_own(): void
    {
        DB::table('faculties')->insert(['id' => (string) str()->uuid7(), 'code' => 'DEMO-SCI', 'name' => 'Demo Science']);
        $this->publish();

        $this->assertSame(3, DB::table('faculties')->count());
        $this->assertSame('Demo Science', DB::table('faculties')->where('code', 'DEMO-SCI')->value('name'));
    }

    /**
     * @return PortalHydrationLedger the record of a real load of the demo-shaped institutional feed
     */
    private function publish(): PortalHydrationLedger
    {
        PortalFeed::boot();
        if (! $this->published) {
            $this->published = true;
            $this->rows();
        }

        return $this->hydrate();
    }

    private function rows(): void
    {
        PortalFeed::insert('faculties', [
            ['faculty_code' => 'FOC', 'name' => 'Faculty of Computing', 'status' => 'active'],
            ['faculty_code' => 'FBA', 'name' => 'Faculty of Business', 'status' => 'active'],
        ]);
        PortalFeed::insert('departments', [
            ['department_code' => 'CSC', 'faculty_code' => 'FOC', 'name' => 'Computer Science', 'status' => 'active'],
            ['department_code' => 'BUS', 'faculty_code' => 'FBA', 'name' => 'Business Studies', 'status' => 'active'],
        ]);
        PortalFeed::insert('academic_sessions', [
            ['session_code' => '2026-2027', 'label' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31', 'status' => 'active'],
            ['session_code' => '2025-2026', 'label' => '2025/2026', 'starts_on' => '2025-09-01', 'ends_on' => '2026-07-31', 'status' => 'active'],
        ]);
        PortalFeed::insert('terms', [
            ['term_code' => '2026-2027-1', 'session_code' => '2026-2027', 'position' => 1, 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-15', 'status' => 'active'],
            ['term_code' => '2026-2027-2', 'session_code' => '2026-2027', 'position' => 2, 'starts_on' => '2027-01-10', 'ends_on' => '2027-05-30', 'status' => 'active'],
            ['term_code' => '2025-2026-1', 'session_code' => '2025-2026', 'position' => 1, 'starts_on' => '2025-09-01', 'ends_on' => '2025-12-15', 'status' => 'active'],
        ]);
        PortalFeed::insert('cohorts', [['cohort_code' => 'FT-2026', 'label' => '2026 Full-time', 'status' => 'active']]);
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
