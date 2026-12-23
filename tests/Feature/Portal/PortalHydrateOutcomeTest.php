<?php

namespace Tests\Feature\Portal;

use App\Enums\PortalFeedOutcome;
use App\Models\PortalFeedRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\BuildsPortalPicture;
use Tests\Support\PortalFeed;
use Tests\Support\RunsPortalHydration;
use Tests\TestCase;

/**
 * What a load says about how far it got, when nothing about it is broken.
 *
 * A feed with no rows, a replay that moved nothing and a run the operator capped all print small numbers, and a
 * receipt that cannot tell them apart teaches an operator to distrust the number. These cases hold the finished
 * reads as finished, keep a capped read from announcing a complete population, and keep a preview from leaving so
 * much as a receipt behind.
 */
final class PortalHydrateOutcomeTest extends TestCase
{
    use BuildsPortalCatalogue;
    use BuildsPortalDelivery;
    use BuildsPortalPicture;
    use RefreshDatabase;
    use RunsPortalHydration;

    #[Test]
    public function a_feed_that_publishes_nothing_is_a_finished_read_rather_than_a_failure(): void
    {
        PortalFeed::boot();

        $run = $this->hydrate();

        $this->assertSame(0, $run['exit']);
        $this->assertStringContainsString('published no record', $run['output']);
        $this->assertStringContainsString('every view it walked finished', $run['output']);
        $this->assertGreaterThan(0, PortalFeedRun::query()->where('outcome', PortalFeedOutcome::Completed->value)->count());
    }

    #[Test]
    public function a_replay_that_moved_nothing_still_files_that_it_finished(): void
    {
        $this->stageFeed();
        $this->hydrate();
        $filed = PortalFeedRun::count();

        $again = $this->hydrate();
        $offerings = PortalFeedRun::query()->where('view', 'offerings')->orderBy('started_at')->pluck('outcome');

        $this->assertSame(0, $again['exit']);
        $this->assertStringContainsString('0 created, 0 corrected', $again['output']);
        $this->assertGreaterThan($filed, PortalFeedRun::count(), 'The audit trail is silent on a no-op, so the receipts carry it.');
        $this->assertSame([PortalFeedOutcome::Completed, PortalFeedOutcome::Completed], $offerings->all());
    }

    #[Test]
    public function a_capped_read_names_the_views_that_came_up_short_instead_of_a_finished_population(): void
    {
        $this->stageFeed();

        $run = $this->hydrate(['--limit' => 1]);

        $this->assertSame(0, $run['exit']);
        $this->assertMatchesRegularExpression('/loaded in part: [^\n]*offerings[^\n]*did not carry the whole view it read/', $run['output']);
        $this->assertStringNotContainsString('every view it walked finished', $run['output']);
        $this->assertStringNotContainsString('(partial)', $run['output'], 'The cap is stated in the scope clause, so the outcome word would only repeat it.');
        $this->assertSame(PortalFeedOutcome::Partial, PortalFeedRun::query()->where('view', 'offerings')->value('outcome'));
    }

    /**
     * The exit code a rehearsal and the CI gate read a short walk as (owner ruling 2026-12-23).
     *
     * A capped load is correct behaviour over data the register will not take twice, so the plain run above exits 0
     * and a scheduled night load stays green. `--strict` is the same run asked as a gate: it must fail, and it must
     * fail without undoing the batches that already committed, or the run the operator is told about would differ
     * from the run that happened.
     */
    #[Test]
    public function a_short_walk_that_a_strict_run_was_asked_to_fail_still_leaves_the_registers_as_loaded(): void
    {
        $this->stageFeed();

        $run = $this->hydrate(['--limit' => 1, '--strict' => true]);

        $this->assertSame(1, $run['exit']);
        $this->assertStringContainsString('Strict mode reads a short walk as a failed run', $run['output']);
        $this->assertStringContainsString('offerings', $run['output']);
        $this->assertGreaterThan(0, DB::table('faculties')->count(), 'The pass the cap cleared keeps what it wrote.');
        $this->assertSame(PortalFeedOutcome::Partial, PortalFeedRun::query()->where('view', 'offerings')->value('outcome'));
    }

    #[Test]
    public function a_strict_run_that_carried_every_view_it_walked_is_a_passing_run(): void
    {
        $this->stageFeed();

        $run = $this->hydrate(['--strict' => true]);

        $this->assertSame(0, $run['exit'], 'A gate that fails on nothing loaded would train an operator to ignore it.');
        $this->assertStringNotContainsString('Strict mode', $run['output']);
    }

    #[Test]
    public function a_published_application_is_left_to_the_platform_and_costs_the_load_nothing(): void
    {
        $this->stageFeed();
        PortalFeed::insert('applications', [[
            'application_reference' => 'APP-0001', 'applicant_name' => 'A. Bello', 'programme_code' => 'BSC',
            'status' => 'offered', 'student_code' => 'STU-000001',
        ]]);

        $run = $this->hydrate();

        $this->assertSame(0, $run['exit']);
        $this->assertStringNotContainsString('APP-0001', $run['output']);
        $this->assertStringNotContainsString('applications', $run['output']);
    }

    #[Test]
    public function a_claim_an_officer_has_to_own_is_reported_and_the_load_still_succeeds(): void
    {
        $this->publishDelivery();
        $this->assign('ASG-NONE', 'STF-99999', 'dean', 'faculty', 'FOC');

        $run = $this->hydrate();

        $this->assertSame(0, $run['exit']);
        $this->assertStringContainsString('no lecturer here holds that staff number', $run['output']);
        $this->assertStringContainsString('every view it walked finished', $run['output']);
        $this->assertSame(0, DB::table('role_grants')->count());
    }

    #[Test]
    public function a_dry_run_persists_no_receipt_and_keeps_no_picture(): void
    {
        $this->allow();
        $this->stageFeed();
        $this->publishPicture();

        $run = $this->hydrate(['--dry-run' => true]);

        $this->assertSame(0, $run['exit']);
        $this->assertSame(0, DB::table('portal_feed_runs')->count());
        $this->assertSame(0, DB::table('portal_feed_records')->count());
        $this->assertSame(0, DB::table('files')->count());
        $this->assertSame(0, DB::table('student_photos')->count());
    }
}
