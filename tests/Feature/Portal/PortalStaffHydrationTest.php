<?php

namespace Tests\Feature\Portal;

use App\Enums\PortalFeedAuditAction;
use App\Models\AuditLog;
use App\Models\Lecturer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * What the staff pass does with a roster that infers rather than records.
 *
 * `teaching_eligible` answers whether a person advises any programme at all, and the primary department is the
 * first code among the programmes they advise. Neither is a fact the institution wrote down about the person, and
 * a lecturer's department here is a record a person typed on the people desk — so the pass reads the inference,
 * names it beside the record, and leaves the register standing for an officer to settle.
 */
final class PortalStaffHydrationTest extends TestCase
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
    public function a_department_the_roster_infers_is_claimed_rather_than_written_over_a_lecturers_own(): void
    {
        $this->publishDelivery();
        $lecturer = Lecturer::factory()->create([
            'staff_number' => 'STF-00001',
            'department_id' => $this->department('BUS'),
        ]);

        $ledger = $this->publishDelivery(lecturers: true);
        $claim = $this->exceptionAbout($ledger, 'staff STF-00001');

        $this->assertStringContainsString('the feed infers CSC as their primary department', $claim);
        $this->assertStringContainsString('the first code among', $claim);
        $this->assertStringContainsString('while the register holds BUS', $claim);
        $this->assertStringContainsString('a person settles it on the people desk', $claim);
        $this->assertSame($this->department('BUS'), DB::table('lecturers')->where('id', $lecturer->id)->value('department_id'));
        $this->assertSame(0, AuditLog::where('action', PortalFeedAuditAction::Corrected->value)->count());
        $this->assertArrayNotHasKey('lecturers', $ledger->tables());
    }

    #[Test]
    public function a_person_the_rating_spells_as_no_in_another_casing_is_left_unmentioned(): void
    {
        $this->publishDelivery();
        PortalFeed::insert('staff', [
            ['staff_code' => 'STF-00003', 'full_name' => 'Ms C. Bello', 'institutional_email' => 'c.bello@adin.test', 'primary_department_code' => 'CSC', 'staff_category' => 'academic', 'status' => 'active', 'teaching_eligible' => 'False'],
        ]);

        $ledger = $this->publishDelivery(lecturers: true);

        // The roster publishes the rating as text, and a casing the reader could not hear reports a person the
        // institution never rated as a lecturer the feed is only waiting to be asked about.
        $this->assertSame([], $this->refusalsFor($ledger, 'staff STF-00003'));
    }

    #[Test]
    public function an_inferred_department_the_register_already_holds_asks_for_no_confirmation(): void
    {
        $this->publishDelivery();
        $lecturer = Lecturer::factory()->create([
            'staff_number' => 'STF-00001',
            'department_id' => $this->department('CSC'),
        ]);

        $ledger = $this->publishDelivery(lecturers: true);
        $claim = $this->exceptionAbout($ledger, 'staff STF-00001');

        $this->assertStringContainsString('the register holds the same department', $claim);
        $this->assertStringContainsString('asks for nothing', $claim);
        $this->assertSame($this->department('CSC'), DB::table('lecturers')->where('id', $lecturer->id)->value('department_id'));
    }
}
