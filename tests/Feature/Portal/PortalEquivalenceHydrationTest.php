<?php

namespace Tests\Feature\Portal;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The requirement an offering was scheduled against, landed as a link between the two registers.
 *
 * The equivalence is the shape a delivery officer confirms rather than a fact a feed asserts: the portal names a
 * requirement key, and this application asks a person for the note, the timestamp and the account behind them. So
 * a row that resolves is placed empty-handed, and a row that does not is reported by the reference it failed on.
 */
final class PortalEquivalenceHydrationTest extends TestCase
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
    public function a_requirement_the_portal_answered_lands_as_a_link_awaiting_confirmation(): void
    {
        $this->publishDelivery();
        $this->answer('REQ-CSC101', 'CSC101-2026-2027-1', 'BSC-100-CSC101');

        $ledger = $this->publishDelivery();
        $link = DB::table('offering_curriculum_courses')->sole();

        $this->assertSame($this->offered('CSC101-2026-2027-1'), $link->offering_id);
        $this->assertSame('BSC-100-CSC101', $link->equivalence_reference);
        $this->assertNull($link->linked_by, 'A confirmation is an officer\'s act, not news the feed brings.');
        $this->assertNull($link->confirmation_note);
        $this->assertNull($link->confirmed_at);
        $this->assertSame(1, $ledger->tables()['offering_curriculum_courses']['created']);
    }

    #[Test]
    public function an_offering_the_feed_has_not_placed_is_reported_rather_than_linked(): void
    {
        $this->publishDelivery();
        $this->answer('REQ-ACC999', 'ACC999-2031-2032-1', 'BSC-100-CSC101');

        $ledger = $this->publishDelivery();

        $this->assertSame(0, DB::table('offering_curriculum_courses')->count());
        $this->assertStringContainsString('names offerings ACC999-2031-2032-1', $this->exceptionAbout($ledger, 'REQ-ACC999'));
    }

    #[Test]
    public function a_reference_the_plan_holds_nothing_for_is_reported_by_the_part_that_failed(): void
    {
        $this->publishDelivery();
        $this->answer('REQ-SHAPE', 'CSC101-2026-2027-1', 'BSC-100');
        $this->answer('REQ-PHI999', 'GST111-2026-2027-1', 'BSC-100-PHI999');

        $ledger = $this->publishDelivery();

        $this->assertSame(0, DB::table('offering_curriculum_courses')->count());
        $this->assertStringContainsString('is not a programme, a level and a course', $this->exceptionAbout($ledger, 'REQ-SHAPE'));
        $this->assertStringContainsString('names courses PHI999', $this->exceptionAbout($ledger, 'REQ-PHI999'));
    }

    #[Test]
    public function a_substitution_the_portal_says_someone_approved_is_reported_beside_the_link(): void
    {
        $this->publishDelivery();
        $this->answer('REQ-GST', 'GST111-2026-2027-1', 'BSC-100-GST111', 'The unit moved schools.', 'STF-00001');

        $ledger = $this->publishDelivery();
        $link = DB::table('offering_curriculum_courses')->sole();

        // The link is placed because the requirement is answered; the approval is reported because the note
        // these registers ask for is this installation's officer writing it against the link.
        $this->assertSame('BSC-100-GST111', $link->equivalence_reference);
        $this->assertNull($link->linked_by);
        $this->assertStringContainsString('stands in for another course', $this->exceptionAbout($ledger, 'REQ-GST'));
        $this->assertStringContainsString('STF-00001', $this->exceptionAbout($ledger, 'REQ-GST'));
    }

    #[Test]
    public function a_replay_leaves_the_link_and_the_trail_as_they_were(): void
    {
        $this->publishDelivery();
        $this->answer('REQ-CSC101', 'CSC101-2026-2027-1', 'BSC-100-CSC101');
        $sealed = $this->trail();

        $second = $this->publishDelivery();
        $third = $this->publishDelivery();
        $counts = $third->tables()['offering_curriculum_courses'];

        $this->assertSame(1, $second->tables()['offering_curriculum_courses']['created']);
        $this->assertSame(0, $third->totals()['created']);
        $this->assertSame(1, $counts['skipped']);
        $this->assertSame($sealed + 1, $this->trail());
        $this->assertSame(1, DB::table('offering_curriculum_courses')->count());
    }

    /**
     * The portal's own record of the requirement an offering was scheduled against.
     */
    private function answer(string $key, string $offering, string $requirement, ?string $reason = null, ?string $approved = null): void
    {
        PortalFeed::insert('offering_requirements', [[
            'link_key' => $key,
            'offering_code' => $offering,
            'requirement_key' => $requirement,
            'substitution_reason' => $reason,
            'approved_by_staff_code' => $approved,
            'approved_at' => $approved === null ? null : '2026-11-20 09:00:00',
        ]]);
    }
}
