<?php

namespace Tests\Feature\Portal;

use App\Models\Department;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The department that carries the units several programmes require as general studies.
 *
 * The view answers every course with one owning department, which for a unit two programmes share is whichever
 * one sorts first rather than the school that teaches it. An installation names a record it really keeps, and
 * these pins are that decision: the shared units land on it, a unit the view genuinely owns keeps the owner the
 * desk gave it, and a code no register holds is reported as a gap rather than filled in with a new record.
 *
 * Each stand opens on an installation whose officers have already approved the general track its pathways are
 * recorded against, so the refusals counted below are the ownership decisions under test and nothing else.
 */
final class PortalGeneralStudiesHydrationTest extends TestCase
{
    use BuildsPortalCatalogue;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function the_general_studies_record_an_installation_keeps_carries_the_units_two_programmes_share(): void
    {
        $this->publishApproved();
        $this->openGeneralStudies();
        config(['portal.general_studies_department' => 'GST']);

        $ledger = $this->publish();

        $this->assertSame($this->department('GST'), $this->owner('GST111'));
        $this->assertSame($this->department('CSC'), $this->owner('CSC101'));
        $this->assertSame(1, $ledger->tables()['courses']['updated']);
        $this->assertSame(0, $ledger->totals()['refused']);
    }

    #[Test]
    public function a_unit_the_general_studies_record_does_not_carry_keeps_the_owner_the_desk_gave_it(): void
    {
        $this->publishApproved();
        $this->openGeneralStudies();
        config(['portal.general_studies_department' => 'GST']);
        DB::table('courses')->where('code', 'CSC105')->update(['department_id' => $this->department('BUS')]);

        $ledger = $this->publish();

        $this->assertSame($this->department('BUS'), $this->owner('CSC105'));
        $this->assertSame(1, $ledger->totals()['refused']);
        $this->assertStringContainsString('would move its department_id', $this->exceptionAbout($ledger, 'courses CSC105'));
    }

    #[Test]
    public function a_general_studies_record_these_registers_do_not_hold_is_reported_and_changes_no_owner(): void
    {
        $this->publishApproved();
        config(['portal.general_studies_department' => 'GST']);

        $ledger = $this->publish();

        $this->assertSame($this->department('BUS'), $this->owner('GST111'));
        $this->assertSame(1, $ledger->totals()['refused']);
        $this->assertStringContainsString('GST is not a department these registers hold', $this->exceptionAbout($ledger, 'General studies'));
    }

    /** The department carrying the unit named, which is the record that teaches it. */
    private function owner(string $code): string
    {
        return (string) DB::table('courses')->where('code', $code)->value('department_id');
    }

    /** An officer opens the school these registers keep for institution-wide units, outside the feed. */
    private function openGeneralStudies(): void
    {
        Department::factory()->create([
            'faculty_id' => DB::table('faculties')->where('code', 'FBA')->value('id'),
            'code' => 'GST',
            'name' => 'General Studies',
        ]);
    }
}
