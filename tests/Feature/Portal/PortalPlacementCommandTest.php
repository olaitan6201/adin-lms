<?php

namespace Tests\Feature\Portal;

use App\Models\PlacementAcceptance;
use App\Models\PlacementUpdate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalPlacement;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The console seam over the handover: whose name it will take, how far it goes, and what it prints back.
 *
 * The resolving and queueing rules are held by the handover's own tests, so this file only checks that the command
 * stops before a row is touched when the operator named nobody who can file a review item, and that its report
 * agrees with the queue the run left behind.
 */
final class PortalPlacementCommandTest extends TestCase
{
    use BuildsPortalPlacement;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_run_that_names_no_registrar_stops_before_it_reads_a_row(): void
    {
        $this->loadAcademics();
        $this->openRegistrations();

        $run = $this->placements();

        $this->assertSame(1, $run['exit']);
        $this->assertStringContainsString('Name the account the review items are filed under', $run['output']);
        $this->assertDatabaseEmpty('official_registrations');
        $this->assertDatabaseEmpty('placement_updates');
    }

    #[Test]
    public function an_account_that_holds_no_registrar_authority_hands_nothing(): void
    {
        $this->loadAcademics();
        $this->openRegistrations();
        $officer = $this->academicUser('institutional_admin');

        $refused = $this->placements(['--registrar' => $officer->id]);
        $absent = $this->placements(['--registrar' => (string) fake()->uuid()]);

        $this->assertSame(1, $refused['exit']);
        $this->assertStringContainsString('holds no registrar authority', $refused['output']);
        $this->assertStringNotContainsString($officer->email, $refused['output']);
        $this->assertSame(1, $absent['exit']);
        $this->assertStringContainsString('No account holds that identifier.', $absent['output']);
        $this->assertDatabaseEmpty('placement_updates');
    }

    #[Test]
    public function a_dry_run_reports_the_same_tally_and_queues_no_review_item(): void
    {
        $this->loadAcademics();
        $this->openRegistrations();
        $registrar = $this->registrar();

        $run = $this->placements(['--registrar' => $registrar->id, '--dry-run' => true]);

        $this->assertSame(0, $run['exit']);
        $this->assertStringContainsString('no review item was queued', $run['output']);
        $this->assertStringContainsString('2 would hand for review', $run['output']);
        $this->assertDatabaseEmpty('official_registrations');
        $this->assertDatabaseEmpty('placement_updates');
    }

    #[Test]
    public function the_command_hands_the_current_standings_and_approves_nothing(): void
    {
        $this->loadAcademics();
        $this->openRegistrations();
        $registrar = $this->registrar();

        $run = $this->placements(['--registrar' => $registrar->id]);

        $this->assertSame(0, $run['exit']);
        $this->assertStringContainsString('2 handed for review', $run['output']);
        $this->assertSame(2, PlacementUpdate::count());
        $this->assertSame([$registrar->id, $registrar->id], PlacementUpdate::pluck('submitted_by')->all());
        $this->assertSame(0, PlacementAcceptance::count());
        $this->assertStringContainsString(route('admin.placements.index'), $run['output']);
    }

    #[Test]
    public function a_standing_left_for_a_person_is_named_and_the_run_still_succeeds(): void
    {
        $this->loadAcademics();
        $this->openRegistration('REG-2026-2027-000001');
        $registrar = $this->registrar();

        $run = $this->placements(['--registrar' => $registrar->id]);

        $this->assertSame(0, $run['exit']);
        $this->assertStringContainsString('left standing for a person', $run['output']);
        $this->assertStringContainsString('REG-2026-2027-000002', $run['output']);
        $this->assertSame(1, PlacementUpdate::count());
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{exit: int, output: string}
     */
    private function placements(array $options = []): array
    {
        $exit = Artisan::call('portal:placements', $options);

        return ['exit' => $exit, 'output' => Artisan::output()];
    }
}
