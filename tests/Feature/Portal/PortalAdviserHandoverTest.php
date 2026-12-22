<?php

namespace Tests\Feature\Portal;

use App\Models\Lecturer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * What the feed does with the one roster word that is not a role.
 *
 * An advisorship is scoped to a programme, and no grant these registers hold names a programme: what the portal
 * records is a person answering for the units it carries, which is the lecturer an offering is assigned to. So
 * one assignment becomes one handover per unit, and the breadth that adds is stated on the line rather than
 * buried in a mapping — including for whoever sets `portal.role_codes` against the advisorship word. The line
 * names the scope the feed publishes and the halves it does not, and the run leaves the teaching team, the role
 * grants and every offering's lead exactly as it found them: a handover is a claim an officer reads, never a write.
 */
final class PortalAdviserHandoverTest extends TestCase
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
    public function an_advisorship_is_handed_over_as_the_lecturer_of_each_unit_its_programme_carries(): void
    {
        $this->publishDelivery();
        $account = $this->account('STF-00001');
        $this->answer('REQ-CSC101', 'CSC101-2026-2027-1', 'BSC-100-CSC101');
        $this->answer('REQ-GST111', 'GST111-2026-2027-1', 'BSC-100-GST111');
        $this->answer('REQ-CSC105', 'CSC105-2026-2027-2', 'MSC-100-CSC105');
        $this->assign('ASG-ADV', 'STF-00001', 'course_advisor', 'programme', 'BSC');

        $ledger = $this->publishDelivery();
        $claims = $this->refusalsFor($ledger, 'staff_role_assignments ASG-ADV');

        $this->assertCount(2, $claims, 'the unit another programme carries is not handed over');
        foreach (['CSC101-2026-2027-1', 'GST111-2026-2027-1'] as $code) {
            $claim = $this->exceptionAbout($ledger, 'ASG-ADV ('.$code.')');
            $this->assertStringContainsString('the portal gives course_advisor over programme BSC', $claim);
            $this->assertStringContainsString('the lecturer the unit is assigned to', $claim);
            $this->assertStringContainsString(
                'programme BSC is the whole scope the feed publishes — no level and no academic session come with it',
                $claim,
                'a claim over one unit says what the roster scoped it by',
            );
            $this->assertStringContainsString(
                'authority:grant '.$account.' lecturer offering:'.$this->offered($code),
                $claim,
            );
        }
    }

    #[Test]
    public function a_handed_advisorship_writes_no_teaching_team_and_grants_no_role(): void
    {
        $this->publishDelivery();
        $this->account('STF-00001');
        $this->answer('REQ-CSC101', 'CSC101-2026-2027-1', 'BSC-100-CSC101');
        $this->assign('ASG-ADV', 'STF-00001', 'course_advisor', 'programme', 'BSC');
        [$grants, $teams, $leads] = $this->authorityHeld();

        $ledger = $this->publishDelivery();

        $this->assertCount(1, $this->refusalsFor($ledger, 'ASG-ADV (CSC101-2026-2027-1)'));
        $this->assertSame($grants, DB::table('role_grants')->count());
        $this->assertSame($teams, DB::table('teaching_allocations')->count());
        $this->assertSame($leads, DB::table('offerings')->whereNotNull('lead_lecturer_id')->count());
    }

    #[Test]
    public function a_programme_that_carries_no_unit_here_leaves_the_advisorship_nowhere_to_land(): void
    {
        $this->publishDelivery();
        $this->account('STF-00001');
        $this->assign('ASG-MBA', 'STF-00001', 'course_advisor', 'programme', 'MBA');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'no offering here answers a requirement of programme MBA',
            $this->exceptionAbout($ledger, 'staff_role_assignments ASG-MBA'),
        );
        $this->assertCount(1, $this->refusalsFor($ledger, 'ASG-MBA'));
    }

    #[Test]
    public function an_advisorship_scoped_somewhere_other_than_a_programme_is_not_read_as_a_unit_list(): void
    {
        $this->publishDelivery();
        $this->account('STF-00001');
        $this->answer('REQ-CSC101', 'CSC101-2026-2027-1', 'BSC-100-CSC101');
        $this->assign('ASG-ADV', 'STF-00001', 'course_advisor', 'department', 'CSC');

        $ledger = $this->publishDelivery();
        $claim = $this->exceptionAbout($ledger, 'staff_role_assignments ASG-ADV');

        $this->assertStringContainsString('the portal scopes an advisorship over a department', $claim);
        $this->assertStringContainsString('the units a programme requires', $claim);
        $this->assertStringNotContainsString('authority:grant', $claim);
    }

    #[Test]
    public function a_programme_the_advisorship_names_but_never_fills_is_reported_once(): void
    {
        $this->publishDelivery();
        $this->account('STF-00001');
        $this->assign('ASG-ADV', 'STF-00001', 'course_advisor', 'programme');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'to a programme without naming one',
            $this->exceptionAbout($ledger, 'staff_role_assignments ASG-ADV'),
        );
        $this->assertCount(1, $this->refusalsFor($ledger, 'ASG-ADV'));
    }

    #[Test]
    public function the_adviser_word_stays_a_unit_list_even_when_someone_maps_it_to_a_role(): void
    {
        $this->publishDelivery();
        $this->account('STF-00001');
        config(['portal.role_codes.course_advisor' => 'head_of_department']);
        $this->answer('REQ-CSC101', 'CSC101-2026-2027-1', 'BSC-100-CSC101');
        $this->assign('ASG-ADV', 'STF-00001', 'course_advisor', 'programme', 'BSC');

        $ledger = $this->publishDelivery();
        $claims = $this->refusalsFor($ledger, 'ASG-ADV');

        $this->assertCount(1, $claims);
        $this->assertStringContainsString('lecturer offering:'.$this->offered('CSC101-2026-2027-1'), $claims[0]);
        $this->assertStringNotContainsString('head_of_department', $claims[0]);
    }

    #[Test]
    public function an_advisorship_for_a_staff_member_no_account_holds_is_reported_once(): void
    {
        $this->publishDelivery();
        $this->answer('REQ-CSC101', 'CSC101-2026-2027-1', 'BSC-100-CSC101');
        $this->assign('ASG-ADV', 'STF-00009', 'course_advisor', 'programme', 'BSC');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'no lecturer here holds that staff number',
            $this->exceptionAbout($ledger, 'staff_role_assignments ASG-ADV'),
        );
        $this->assertCount(1, $this->refusalsFor($ledger, 'ASG-ADV'));
    }

    private function account(string $number): string
    {
        return (string) Lecturer::factory()->create(['staff_number' => $number])->user_id;
    }

    /**
     * Where teaching authority stands before the run is read, so the handover can be shown to have moved nothing.
     *
     * @return array{int, int, int}
     */
    private function authorityHeld(): array
    {
        return [
            DB::table('role_grants')->count(),
            DB::table('teaching_allocations')->count(),
            DB::table('offerings')->whereNotNull('lead_lecturer_id')->count(),
        ];
    }
}
