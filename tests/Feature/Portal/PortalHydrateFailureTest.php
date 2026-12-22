<?php

namespace Tests\Feature\Portal;

use App\Enums\PortalFeedOutcome;
use App\Models\PortalFeedRun;
use App\Services\Portal\PortalReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\PortalFeed;
use Tests\Support\RunsPortalHydration;
use Tests\TestCase;

/**
 * The reads a load must not report as successes, and the exit code that tells an operator to stop.
 *
 * A portal that is down, a published view that stopped carrying a column and a row that contradicts its own
 * contract all leave the registers holding whatever earlier batches committed, which is why the answer cannot be a
 * count: a short number and a broken walk print alike. Each of these has to fail the command and name the layer
 * that broke, because the operator's next step differs — one is a host to wake, one is a view to republish, and one
 * is a row the institution has to correct before the load can be trusted.
 */
final class PortalHydrateFailureTest extends TestCase
{
    use BuildsPortalCatalogue;
    use BuildsPortalDelivery;
    use RefreshDatabase;
    use RunsPortalHydration;

    #[Test]
    public function a_feed_whose_credentials_are_complete_but_will_not_open_is_reported_as_unreadable(): void
    {
        config([
            'portal.connection' => 'portal_test',
            'portal.view_database' => 'portalro_test',
            'database.connections.portal_test' => [
                'driver' => 'mysql',
                'host' => '127.0.0.1',
                'port' => 1,
                'database' => 'portalro_test',
                'username' => 'portalro_reader',
                'charset' => 'utf8mb4',
                'prefix' => '',
                'unix_socket' => '',
            ],
        ]);
        $this->assertTrue(app(PortalReader::class)->available(), 'Configuration is a shape, not a read that happened.');

        $run = $this->hydrate();

        $this->assertSame(1, $run['exit']);
        $this->assertStringContainsString('could not be read', $run['output']);
        $this->assertStringContainsString('Ask the portal publisher', $run['output']);
        $this->assertSame(0, DB::table('faculties')->count());
        $this->assertSame(0, PortalFeedRun::count(), 'A walk that never opened has no read to file.');
    }

    #[Test]
    public function a_published_view_that_stopped_carrying_a_column_the_contract_reads_stops_before_anything_lands(): void
    {
        $this->stageFeed();
        // A SQLite stand-in hands back a row without the column rather than refusing the select, because it reads a
        // double-quoted name it cannot resolve as a string. A server refuses the query outright. Either way the
        // contract is what went unanswered, and the load stops before the view's first row is placed.
        DB::connection(PortalFeed::CONNECTION)->statement('ALTER TABLE programmes DROP COLUMN owning_faculty_code');

        $run = $this->hydrate();

        $this->assertSame(1, $run['exit']);
        $this->assertStringContainsString('does not answer its contract', $run['output']);
        $this->assertStringContainsString('owning_faculty_code', $run['output']);
        $this->assertSame(0, DB::table('programmes')->count());
    }

    #[Test]
    public function a_row_the_contract_cannot_hold_is_a_failed_read_and_a_failing_exit(): void
    {
        PortalFeed::boot();
        PortalFeed::insert('faculties', [[
            'faculty_code' => 'FOC', 'name' => 'Computing', 'status' => 'active', 'source_revision' => 'first',
        ]]);

        $run = $this->hydrate(['--view' => 'faculties']);
        $sealed = PortalFeedRun::query()->where('view', 'faculties')->sole();

        $this->assertSame(1, $run['exit']);
        $this->assertStringContainsString('does not answer its contract', $run['output']);
        $this->assertStringContainsString('publishes first where a replay counter belongs', $run['output']);
        $this->assertSame(PortalFeedOutcome::Failed, $sealed->outcome);
        $this->assertSame(0, DB::table('faculties')->count());
    }

    #[Test]
    public function a_view_the_publisher_stopped_exporting_keeps_the_rows_already_committed_and_files_nothing_for_itself(): void
    {
        $this->stageFeed();
        DB::connection(PortalFeed::CONNECTION)->statement('DROP TABLE offerings');

        $run = $this->hydrate();

        $this->assertSame(1, $run['exit']);
        $this->assertStringContainsString('could not be read', $run['output']);
        $this->assertSame(3, DB::table('courses')->count(), 'The view the load finished before the break keeps its rows.');
        $this->assertSame(PortalFeedOutcome::Completed, PortalFeedRun::query()->where('view', 'courses')->value('outcome'));
        $this->assertSame(0, DB::table('offerings')->count());
        $this->assertSame(0, PortalFeedRun::query()->where('view', 'offerings')->count(), 'A view that never resolved was never read, so it has no counters to file.');
    }
}
