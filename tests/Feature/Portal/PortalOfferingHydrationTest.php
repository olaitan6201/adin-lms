<?php

namespace Tests\Feature\Portal;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The delivery register read from the institutional feed, as a draft an officer finishes.
 *
 * An imported offering carries what the portal actually publishes about it: its own code, the term from the
 * calendar the same load placed, the section and the delivery mode. Everything the view cannot answer for —
 * the curriculum placement, the coordinator, the approval — stays empty and is reported, because an offering
 * that looked published on the strength of a feed would let a learner into a course no one approved.
 */
final class PortalOfferingHydrationTest extends TestCase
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
    public function an_offering_the_portal_scheduled_arrives_as_a_draft_a_desk_finishes(): void
    {
        $ledger = $this->publishDelivery();

        $offering = DB::table('offerings')->where('external_offering_id', 'CSC101-2026-2027-1')->sole();
        $this->assertSame('draft', $offering->status);
        $this->assertSame($this->semester('2026-2027', 1), $offering->semester_id);
        $this->assertSame('A', $offering->section);
        $this->assertSame('online', $offering->delivery_mode);
        $this->assertNull($offering->curriculum_course_id);
        $this->assertNull($offering->approved_by);
        $this->assertSame(3, $ledger->tables()['offerings']['created']);
        $this->assertSame(3, DB::table('offerings')->count());
    }

    #[Test]
    public function two_offerings_the_portal_scheduled_in_one_section_are_kept_apart(): void
    {
        $this->publishDelivery();

        $first = DB::table('offerings')->where('external_offering_id', 'CSC101-2026-2027-1')->sole();
        $shared = DB::table('offerings')->where('external_offering_id', 'GST111-2026-2027-1')->sole();
        $this->assertSame($first->semester_id, $shared->semester_id);
        $this->assertSame($first->section, $shared->section);
        $this->assertNotSame($first->id, $shared->id);
    }

    #[Test]
    public function a_term_the_published_calendar_does_not_carry_leaves_the_offering_without_a_date(): void
    {
        $this->publishDelivery();
        PortalFeed::insert('offerings', [$this->offering('ACC111-2031-2032-1', 'ACC111', '2031-2032-1')]);

        $ledger = $this->publishDelivery();

        $offering = DB::table('offerings')->where('external_offering_id', 'ACC111-2031-2032-1')->sole();
        $this->assertNull($offering->semester_id);
        $this->assertSame('draft', $offering->status);
        $this->assertSame('A', $offering->section);
        $this->assertSame(1, $ledger->tables()['offerings']['created']);
        $this->assertStringContainsString('the published calendar does not carry', $this->exceptionAbout($ledger, 'ACC111-2031-2032-1'));
    }

    #[Test]
    public function a_term_the_calendar_later_publishes_fills_the_offering_that_arrived_without_one(): void
    {
        $this->publishDelivery();
        PortalFeed::insert('offerings', [$this->offering('ACC111-2031-2032-1', 'ACC111', '2031-2032-1')]);
        $this->publishDelivery();

        PortalFeed::insert('academic_sessions', [[
            'session_code' => '2031-2032', 'label' => '2031/2032', 'starts_on' => '2031-10-01', 'ends_on' => '2032-08-31', 'is_current' => '0', 'status' => 'active',
        ]]);
        PortalFeed::insert('terms', [[
            'term_code' => '2031-2032-1', 'session_code' => '2031-2032', 'position' => 1, 'label' => 'First', 'starts_on' => '2031-10-01', 'ends_on' => '2032-02-28', 'status' => 'active',
        ]]);

        $ledger = $this->publishDelivery();
        $offering = DB::table('offerings')->where('external_offering_id', 'ACC111-2031-2032-1')->sole();

        // A semester no one chose is a gap the calendar closes rather than a decision the feed is overwriting.
        $this->assertSame($this->semester('2031-2032', 1), $offering->semester_id);
        $this->assertSame(1, $ledger->tables()['offerings']['updated']);
        $this->assertSame([], $this->refusalsFor($ledger, 'ACC111-2031-2032-1'));
    }

    #[Test]
    public function a_delivery_mode_the_registers_do_not_hold_leaves_the_desk_value_in_place(): void
    {
        $this->publishDelivery();
        PortalFeed::republish('offerings', ['offering_code' => 'CSC105-2026-2027-2'], ['delivery_mode' => 'distance']);

        $ledger = $this->publishDelivery();

        $this->assertSame('face-to-face', DB::table('offerings')->where('external_offering_id', 'CSC105-2026-2027-2')->value('delivery_mode'));
        $this->assertSame(0, $ledger->tables()['offerings']['updated']);
        $this->assertStringContainsString('not a delivery mode these registers hold', $this->exceptionAbout($ledger, 'CSC105-2026-2027-2'));
    }

    #[Test]
    public function an_offering_the_portal_later_archives_is_reported_rather_than_written(): void
    {
        $this->publishDelivery();
        PortalFeed::republish('offerings', ['offering_code' => 'GST111-2026-2027-1'], ['status' => 'archived']);

        $ledger = $this->publishDelivery();

        $this->assertSame('draft', DB::table('offerings')->where('external_offering_id', 'GST111-2026-2027-1')->value('status'));
        $this->assertSame(0, $ledger->tables()['offerings']['updated']);
        $this->assertStringContainsString('the portal marks it archived', $this->exceptionAbout($ledger, 'GST111-2026-2027-1'));
    }

    #[Test]
    public function an_officers_own_decision_about_a_portal_offering_survives_the_next_load(): void
    {
        $this->publishDelivery();
        $id = $this->offered('CSC101-2026-2027-1');
        DB::table('offerings')->where('id', $id)->update(['status' => 'unpublished', 'updated_at' => now()]);

        $ledger = $this->publishDelivery();

        $this->assertSame('unpublished', DB::table('offerings')->where('id', $id)->value('status'));
        $this->assertStringContainsString('would move its status', $this->exceptionAbout($ledger, 'CSC101-2026-2027-1'));
    }

    #[Test]
    public function an_offering_the_desk_registered_by_hand_is_the_one_the_portal_load_finds(): void
    {
        $this->deliverCalendar();
        $this->publishApproved();
        $placement = $this->placement('CSC101');
        $id = (string) Str::uuid7();
        $semester = $this->semester('2026-2027', 1);

        // Hand intake mints the same reference shape the portal publishes, so the load has to find the row a
        // person registered rather than place a second offering beside it and orphan the placement on it.
        DB::table('offerings')->insert([
            'id' => $id,
            'external_offering_id' => 'CSC101-2026-2027-1',
            'curriculum_course_id' => $placement,
            'semester_id' => $semester,
            'section' => 'A',
            'status' => 'draft',
            'delivery_mode' => 'online',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ledger = $this->publishDelivery();

        $this->assertSame($id, $this->offered('CSC101-2026-2027-1'));
        $this->assertSame($placement, DB::table('offerings')->where('id', $id)->value('curriculum_course_id'));
        $this->assertSame(2, $ledger->tables()['offerings']['created']);
        $this->assertSame(1, $ledger->tables()['offerings']['skipped']);
        $this->assertSame(0, $ledger->tables()['offerings']['updated']);

        $this->assertSame($id, $this->offered('CSC101-2026-2027-1'));
        $this->assertSame($placement, DB::table('offerings')->where('id', $id)->value('curriculum_course_id'));
        $this->assertSame(2, $ledger->tables()['offerings']['created']);
        $this->assertSame(1, $ledger->tables()['offerings']['skipped']);
        $this->assertSame(0, $ledger->tables()['offerings']['updated']);
    }

    /**
     * A placement the catalogue load wrote for one course, which is what an offering points a learner at.
     */
    private function placement(string $code): string
    {
        return (string) DB::table('curriculum_courses')->where('course_id', $this->course($code))->value('id');
    }
}
