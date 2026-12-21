<?php

namespace Tests\Feature\Portal;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The console seam over the hydration pipeline: what it refuses, how far it goes, and what it reports.
 *
 * The rules each pass applies are held by that pass's own test, so this file only checks that the command reads
 * the feed it was pointed at, stops where the operator asked, and prints the same counts the ledger carries. A
 * receipt that disagreed with the trail it wrote would be worse than no receipt.
 */
final class PortalHydrateCommandTest extends TestCase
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
    public function a_feed_that_cannot_be_read_is_refused_with_the_reason(): void
    {
        $run = $this->hydrate(['--dry-run' => true]);

        $this->assertSame(1, $run['exit']);
        $this->assertStringContainsString('is not defined', $run['output']);
        $this->assertSame(0, DB::table('faculties')->count());
    }

    #[Test]
    public function a_view_the_server_lost_is_answered_at_the_feed_rather_than_with_a_build_step(): void
    {
        $this->stageFeed();
        DB::connection(PortalFeed::CONNECTION)->getSchemaBuilder()->drop('faculties');

        $run = $this->hydrate();

        // The command cannot repair a published view, so a missing one has to leave the operator at the portal
        // publisher with this installation's own boundary named back, rather than at a loader this app no longer runs.
        $this->assertSame(1, $run['exit']);
        $this->assertStringContainsString('The published portal feed could not be read', $run['output']);
        $this->assertStringContainsString('only the published database "portalro_test"', $run['output']);
        $this->assertStringContainsString('as an unnamed account is allowed to', $run['output']);
        $this->assertStringContainsString("is the publisher's act", $run['output']);
        $this->assertStringNotContainsString('portal:load-reference', $run['output']);
        $this->assertSame(0, DB::table('faculties')->count());
    }

    #[Test]
    public function a_preview_prints_the_load_it_did_not_make(): void
    {
        $this->stageFeed();

        $run = $this->hydrate(['--dry-run' => true]);

        $this->assertSame(0, $run['exit']);
        $this->assertStringContainsString('no row was written', $run['output']);
        $this->assertStringContainsString('offerings', $run['output']);
        $this->assertSame(0, DB::table('courses')->count());
        $this->assertSame(0, DB::table('offerings')->count());
        $this->assertSame(0, DB::table('enrolments')->count());
        $this->assertSame(0, AuditLog::count());
    }

    #[Test]
    public function a_load_places_the_chain_and_the_next_load_reports_no_news(): void
    {
        $this->stageFeed();

        $first = $this->hydrate();
        $filed = AuditLog::count();
        $trail = $this->trail();

        $this->assertStringContainsString('Portal feed loaded', $first['output']);
        $this->assertSame(3, DB::table('offerings')->count());
        $this->assertSame(3, DB::table('enrolments')->count());
        $this->assertGreaterThan(0, $trail);

        $second = $this->hydrate();

        // A replay of the same extract moves nothing, which is what makes an unattended load safe to re-run.
        $this->assertStringContainsString('0 created, 0 corrected', $second['output']);
        $this->assertSame($filed, AuditLog::count());
        $this->assertSame(3, DB::table('enrolments')->count());
    }

    #[Test]
    public function a_load_stops_after_the_view_it_was_given(): void
    {
        $this->stageFeed();

        $run = $this->hydrate(['--view' => 'programme_requirements']);

        $this->assertSame(0, $run['exit']);
        $this->assertStringContainsString('every view through programme_requirements', $run['output']);
        $this->assertSame(3, DB::table('courses')->count());
        $this->assertSame(0, DB::table('offerings')->count());
        $this->assertSame(0, DB::table('students')->count());
        $this->assertSame(0, DB::table('enrolments')->count());
    }

    #[Test]
    public function a_view_the_feed_leaves_out_of_the_registers_is_named_back(): void
    {
        $this->stageFeed();

        $run = $this->hydrate(['--view' => 'applications']);

        $this->assertSame(1, $run['exit']);
        $this->assertStringContainsString('does not hydrate', $run['output']);
        $this->assertStringContainsString('admission is the platform', $run['output']);
        $this->assertStringContainsString('offerings', $run['output']);
        $this->assertSame(0, DB::table('offerings')->count());
    }

    #[Test]
    public function a_capped_load_reads_the_rows_it_was_asked_for(): void
    {
        $this->stageFeed();

        $run = $this->hydrate(['--limit' => 1]);

        $this->assertSame(0, $run['exit']);
        $this->assertStringContainsString('(capped at 1 per view)', $run['output']);
        $this->assertSame(1, DB::table('students')->count());
        $this->assertSame(1, DB::table('offerings')->count());
        $this->assertSame(1, DB::table('enrolments')->count());
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{exit: int, output: string}
     */
    private function hydrate(array $options = []): array
    {
        $exit = Artisan::call('portal:hydrate', $options);

        return ['exit' => $exit, 'output' => Artisan::output()];
    }
}
