<?php

namespace Tests\Feature\Portal;

use App\Models\AuditLog;
use App\Models\PortalFeedRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The enrolment view applied by the importer that already owns the replay rule.
 *
 * Both the CSV a registrar uploads and the portal's own registrations describe one record, so the counters the
 * feed reports come from the importer's decision rather than from a second copy of it here. What these tests
 * hold is the feed's part: resolve both sides or report the row, never invent one, and let a preview count
 * exactly what the load will.
 */
final class PortalRosterHydrationTest extends TestCase
{
    use BuildsPortalCatalogue;
    use BuildsPortalDelivery;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_registration_lands_on_the_offering_the_same_load_placed(): void
    {
        $ledger = $this->publishDelivery();

        $student = $this->learner('STU-000001');
        $offering = $this->offered('CSC101-2026-2027-1');
        $place = DB::table('enrolments')->where(['student_id' => $student, 'offering_id' => $offering])->sole();
        $this->assertSame('registered', $place->status);
        $this->assertSame(1, (int) $place->source_revision);
        $this->assertSame(3, DB::table('enrolments')->count());
        $this->assertSame(2, DB::table('enrolments')->where('offering_id', $offering)->count());
        $this->assertSame(3, $ledger->tables()['enrolments']['created']);
    }

    #[Test]
    public function a_preview_counts_the_registrations_the_load_produces(): void
    {
        $preview = $this->publishDelivery(writes: false);

        $this->assertSame(0, DB::table('enrolments')->count());
        $this->assertSame(3, $preview->tables()['enrolments']['created']);

        $loaded = $this->publishDelivery();

        $this->assertSame($preview->tables()['enrolments'], $loaded->tables()['enrolments']);
        $this->assertSame($preview->totals(), $loaded->totals());
        $this->assertSame(3, DB::table('enrolments')->count());
    }

    #[Test]
    public function a_replay_changes_nothing_and_adds_no_trail(): void
    {
        $this->publishDelivery();
        $held = DB::table('enrolments')->orderBy('id')->pluck('id')->all();
        $trail = AuditLog::count();

        $second = $this->publishDelivery();

        $this->assertSame(0, $second->tables()['enrolments']['created']);
        $this->assertSame(0, $second->tables()['enrolments']['updated']);
        $this->assertSame(3, $second->tables()['enrolments']['skipped']);
        $this->assertSame($held, DB::table('enrolments')->orderBy('id')->pluck('id')->all());
        $this->assertSame($trail, AuditLog::count());
    }

    #[Test]
    public function a_withdrawal_flips_the_status_and_keeps_the_place_and_its_history(): void
    {
        $this->publishDelivery();
        $before = DB::table('enrolments')->where([
            'student_id' => $this->learner('STU-000001'),
            'offering_id' => $this->offered('GST111-2026-2027-1'),
        ])->sole();
        PortalFeed::republish('enrolments', [
            'student_code' => 'STU-000001',
            'offering_code' => 'GST111-2026-2027-1',
        ], ['status' => 'withdrawn']);

        $ledger = $this->publishDelivery();

        $after = DB::table('enrolments')->where('id', $before->id)->sole();
        $this->assertSame('withdrawn', $after->status);
        // The row was published at revision 2 and the withdrawal republished it, so the register now agrees with the portal.
        $this->assertSame(3, (int) $after->source_revision);
        $this->assertSame(1, $ledger->tables()['enrolments']['updated']);

        // The start evidence the importer recorded on the first load outlives the access it granted.
        $this->assertGreaterThan(0, AuditLog::where('subject_key', AuditLog::key('enrolments', $after->id))->count());
    }

    #[Test]
    public function a_registration_naming_an_offering_the_feed_has_not_placed_never_stubs_one(): void
    {
        $this->publishDelivery();
        PortalFeed::insert('enrolments', [
            ['student_code' => 'STU-000001', 'offering_code' => 'MTH999-2031-2032-1', 'registration_code' => 'REG-2026-2027-000001', 'status' => 'registered'],
        ]);

        $ledger = $this->publishDelivery();

        $this->assertSame(3, DB::table('enrolments')->count());
        $this->assertSame(3, DB::table('offerings')->count());
        $this->assertStringContainsString('which the feed has not placed', $this->exceptionAbout($ledger, 'MTH999-2031-2032-1'));
    }

    #[Test]
    public function a_row_that_contradicts_the_accepted_payload_at_its_own_revision_stops_itself_not_the_batch(): void
    {
        $this->publishDelivery();
        DB::connection(PortalFeed::CONNECTION)->table('enrolments')
            ->where(['student_code' => 'STU-000001', 'offering_code' => 'CSC101-2026-2027-1'])
            ->update(['status' => 'withdrawn']);
        PortalFeed::republish('enrolments', [
            'student_code' => 'STU-000002',
            'offering_code' => 'CSC101-2026-2027-1',
        ], ['status' => 'withdrawn']);

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString('leaves for reconciliation', $this->exceptionAbout($ledger, 'STU-000001'));
        $this->assertSame('registered', DB::table('enrolments')->where([
            'student_id' => $this->learner('STU-000001'),
            'offering_id' => $this->offered('CSC101-2026-2027-1'),
        ])->value('status'));

        // The contradiction is the first row of the batch, so an update counted after it means the walk went on.
        $this->assertSame(1, $ledger->tables()['enrolments']['updated']);
        $this->assertSame('withdrawn', DB::table('enrolments')->where([
            'student_id' => $this->learner('STU-000002'),
            'offering_id' => $this->offered('CSC101-2026-2027-1'),
        ])->value('status'));
    }

    #[Test]
    public function the_receipt_line_for_a_registration_names_the_enrolment_the_importer_wrote(): void
    {
        $this->publishDelivery();
        $placed = DB::table('enrolments')->pluck('id')->sort()->values()->all();
        $held = PortalFeedRecord::query()->where('view', 'enrolments')->where('target_table', 'enrolments')->pluck('target_id')->sort()->values()->all();

        // The importer owns the write and answers only whether anything changed, so the feed has no identifier to
        // carry onto its own receipt the way a record it placed does. A line that names nothing reads as a row the
        // feed never landed, and a registration the institution later stops exporting goes unreported.
        $this->assertSame($placed, $held);
        $this->assertCount(3, PortalFeedRecord::where('view', 'enrolments')->get());
    }
}
