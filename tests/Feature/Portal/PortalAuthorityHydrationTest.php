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
 * The authority an institutional roster says a person holds, handed to the desk that grants it.
 *
 * Granting a role raises an account's authority version, ends the web sessions it holds and files the act under
 * whoever ran it, so a read-only reconciliation has no business doing any of that on the portal's word. What the
 * pass can do is answer in this installation's own vocabulary — the role case, the canonical scope key, the
 * account a staff number reaches — and hand over the command that places the grant. The command has to be the one
 * the desk accepts, since its whole purpose is being copyable: a claim the role cannot be granted over, or a
 * place the view named without a record, is reported instead of dressed up in a shape that would be rejected.
 */
final class PortalAuthorityHydrationTest extends TestCase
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
    public function an_assignment_that_reaches_an_account_here_is_handed_to_the_desk_that_grants_it(): void
    {
        $this->publishDelivery();
        $account = $this->account('STF-00001');
        $this->assign('ASG-DEAN', 'STF-00001', 'dean', 'faculty', 'FOC');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'authority:grant '.$account.' dean faculty:'.$this->faculty('FOC'),
            $this->exceptionAbout($ledger, 'staff_role_assignments ASG-DEAN'),
        );
        $this->assertSame(0, DB::table('role_grants')->count());
    }

    #[Test]
    public function an_institution_wide_role_needs_no_place_and_is_named_without_one(): void
    {
        $this->publishDelivery();
        $account = $this->account('STF-00001');
        $this->assign('ASG-ICT', 'STF-00001', 'ict_admin', 'institution');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'ict_admin institution-wide',
            $this->exceptionAbout($ledger, 'staff_role_assignments ASG-ICT'),
        );
        $this->assertStringContainsString(
            'authority:grant '.$account.' ict_admin institution',
            $this->exceptionAbout($ledger, 'staff_role_assignments ASG-ICT'),
        );
    }

    #[Test]
    public function an_institution_wide_role_arriving_with_a_code_is_refused_rather_than_narrowed(): void
    {
        $this->publishDelivery();
        $this->account('STF-00001');
        $this->assign('ASG-INST', 'STF-00001', 'registrar', 'institution', 'ADIN');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'names a code for an institution-wide grant',
            $this->exceptionAbout($ledger, 'staff_role_assignments ASG-INST'),
        );
        $this->assertCount(1, $this->refusalsFor($ledger, 'ASG-INST'));
    }

    #[Test]
    public function a_place_the_role_cannot_be_granted_over_is_reported_rather_than_moved_to_a_neighbour(): void
    {
        $this->publishDelivery();
        $this->account('STF-00001');
        $this->assign('ASG-DEPT', 'STF-00001', 'dean', 'department', 'CSC');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'a dean is granted over a faculty',
            $this->exceptionAbout($ledger, 'staff_role_assignments ASG-DEPT'),
        );
        $this->assertCount(1, $this->refusalsFor($ledger, 'ASG-DEPT'));
    }

    #[Test]
    public function a_place_named_without_a_record_is_reported_because_a_grant_has_nothing_to_point_at(): void
    {
        $this->publishDelivery();
        $this->account('STF-00001');
        $this->assign('ASG-BARE', 'STF-00001', 'head_of_department', 'department');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'to a department without naming one',
            $this->exceptionAbout($ledger, 'staff_role_assignments ASG-BARE'),
        );
    }

    #[Test]
    public function a_staff_number_that_reaches_no_account_here_is_reported_as_unbound(): void
    {
        $this->publishDelivery();
        $this->assign('ASG-NONE', 'STF-99999', 'dean', 'faculty', 'FOC');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'no lecturer here holds that staff number',
            $this->exceptionAbout($ledger, 'staff_role_assignments ASG-NONE'),
        );
        $this->assertCount(1, $this->refusalsFor($ledger, 'ASG-NONE'));
    }

    #[Test]
    public function a_department_the_feed_has_not_published_is_reported_by_the_reference_that_failed(): void
    {
        $this->publishDelivery();
        $this->account('STF-00001');
        $this->assign('ASG-LAW', 'STF-00001', 'head_of_department', 'department', 'LAW');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'names departments LAW, which the feed has not placed',
            $this->exceptionAbout($ledger, 'staff_role_assignments ASG-LAW'),
        );
        $this->assertCount(1, $this->refusalsFor($ledger, 'ASG-LAW'));
    }

    #[Test]
    public function a_replay_hands_the_same_claim_over_because_nothing_accepted_it(): void
    {
        $this->publishDelivery();
        $this->account('STF-00001');
        $this->assign('ASG-DEAN', 'STF-00001', 'dean', 'faculty', 'FOC');
        $first = $this->publishDelivery();
        $sealed = $this->trail();

        $again = $this->publishDelivery();

        $this->assertSame($this->refusalsFor($first, 'ASG-DEAN'), $this->refusalsFor($again, 'ASG-DEAN'));
        $this->assertSame($sealed, $this->trail());
        $this->assertSame(0, DB::table('role_grants')->count());
    }

    /**
     * The account a person registers for one staff number, which is the only way a grant has anywhere to land.
     */
    private function account(string $number): string
    {
        return (string) Lecturer::factory()->create(['staff_number' => $number])->user_id;
    }
}
