<?php

namespace Tests\Feature\Portal;

use App\Models\Lecturer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The two vocabularies the authority view arrives in, and what this installation makes of each.
 *
 * The role column is institutional wording rather than the LMS's closed catalogue, so the reading lives in
 * `portal.role_codes` and the handed-over line carries both names: a many-to-one reading gives an officer more
 * breadth than the roster claimed, and the person accepting it has to see that. The place column is institutional
 * wording too, and a place these registers cannot grant over is reported rather than moved to a neighbour of a
 * similar shape — an advisorship is the one word that is read differently rather than refused, and
 * {@see PortalAdviserHandoverTest} covers it. What is never dropped is the gap itself: an untranslated role and a
 * role placed nowhere each leave a line saying which, because a reconciliation that skipped them silently would
 * tell an officer the roster had no such assignment.
 */
final class PortalRoleTranslationTest extends TestCase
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
    public function a_portal_role_this_installation_names_differently_is_handed_over_under_both_names(): void
    {
        $this->publishDelivery();
        $account = $this->account('STF-00001');
        $this->assign('ASG-REG', 'STF-00001', 'registry', 'institution');

        $ledger = $this->publishDelivery();
        $claim = $this->exceptionAbout($ledger, 'staff_role_assignments ASG-REG');

        $this->assertStringContainsString('the portal gives registry institution-wide', $claim);
        $this->assertStringContainsString('these registers call it registrar institution-wide', $claim);
        $this->assertStringContainsString('authority:grant '.$account.' registrar institution', $claim);
    }

    #[Test]
    public function two_portal_roles_read_as_one_case_each_arrive_with_their_own_wording(): void
    {
        $this->publishDelivery();
        $account = $this->account('STF-00001');
        $this->assign('ASG-BOSS', 'STF-00001', 'admin', 'institution');
        $this->assign('ASG-BURSARY', 'STF-00001', 'bursary', 'institution');

        $ledger = $this->publishDelivery();

        foreach (['ASG-BOSS' => 'admin', 'ASG-BURSARY' => 'bursary'] as $key => $published) {
            $claim = $this->exceptionAbout($ledger, 'staff_role_assignments '.$key);
            $this->assertStringContainsString('the portal gives '.$published.' institution-wide', $claim);
            $this->assertStringContainsString('these registers call it institutional_admin', $claim);
            $this->assertStringContainsString('authority:grant '.$account.' institutional_admin institution', $claim);
        }
    }

    #[Test]
    public function a_role_nobody_translated_names_the_table_an_officer_fills_in(): void
    {
        $this->publishDelivery();
        $this->account('STF-00001');
        $this->assign('ASG-PROVOST', 'STF-00001', 'provost', 'faculty', 'FOC');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'calls it provost, which is not a role these registers hold',
            $this->exceptionAbout($ledger, 'staff_role_assignments ASG-PROVOST'),
        );
        $this->assertStringContainsString('portal.role_codes', $this->exceptionAbout($ledger, 'ASG-PROVOST'));
        $this->assertCount(1, $this->refusalsFor($ledger, 'ASG-PROVOST'));
    }

    #[Test]
    public function a_reading_recorded_for_one_installation_is_the_role_the_line_hands_over(): void
    {
        $this->publishDelivery();
        $account = $this->account('STF-00001');
        config(['portal.role_codes.provost' => 'dean']);
        $this->assign('ASG-PROVOST', 'STF-00001', 'provost', 'faculty', 'FOC');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'authority:grant '.$account.' dean faculty:'.$this->faculty('FOC'),
            $this->exceptionAbout($ledger, 'staff_role_assignments ASG-PROVOST'),
        );
    }

    #[Test]
    public function a_reading_that_names_no_case_here_is_reported_as_the_broken_setting_it_is(): void
    {
        $this->publishDelivery();
        $this->account('STF-00001');
        config(['portal.role_codes.provost' => 'vice_chancellor']);
        $this->assign('ASG-PROVOST', 'STF-00001', 'provost', 'faculty', 'FOC');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'portal.role_codes reads provost as vice_chancellor, which is not a role these registers hold',
            $this->exceptionAbout($ledger, 'staff_role_assignments ASG-PROVOST'),
        );
    }

    #[Test]
    public function a_role_the_portal_scopes_to_a_programme_has_no_place_to_be_granted_over(): void
    {
        $this->publishDelivery();
        $this->account('STF-00001');
        config(['portal.role_codes.provost' => 'dean']);
        $this->assign('ASG-PROVOST', 'STF-00001', 'provost', 'programme', 'BSC');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'the portal scopes it to programme BSC, which is not a place these registers grant over',
            $this->exceptionAbout($ledger, 'staff_role_assignments ASG-PROVOST'),
        );
        $this->assertStringNotContainsString('authority:grant', $this->exceptionAbout($ledger, 'ASG-PROVOST'));
    }

    private function account(string $number): string
    {
        return (string) Lecturer::factory()->create(['staff_number' => $number])->user_id;
    }
}
