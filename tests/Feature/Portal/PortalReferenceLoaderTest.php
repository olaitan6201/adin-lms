<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\ImportPortalReferenceDumps;
use App\Services\Portal\PortalReferenceSchema;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\PortalReferenceExport;
use Tests\TestCase;

/**
 * The builder that turns a published export into a local copy of the feed, and the states it refuses to build in.
 *
 * Nothing here dials a server: the loader is judged on what it decides before it dials, since the reference copy is
 * the one place the feed drops a database by a name it read out of a file an officer pointed at. A refusal that
 * costs nothing to run is worth more than a load that has to be undone, and the dry run is what an operator reads
 * before either.
 */
final class PortalReferenceLoaderTest extends TestCase
{
    use PortalReferenceExport;

    /**
     * The publisher builder is reached by hand now, so a test names the approved database the way an
     * operator would rather than leaning on a shipped default.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['portal.view_database' => 'myyoujmp_portalro']);
    }

    #[Test]
    public function no_artisan_command_builds_the_feed_the_application_reads(): void
    {
        // The boundary claim is about what a running installation can do, so it is proven by the command
        // list rather than by the loader still working: an executable path to a base-schema build would
        // make every later read-only assertion about the portal feed untrue.
        $this->assertArrayNotHasKey('portal:load-reference', Artisan::all());
        $this->assertFileDoesNotExist(app_path('Console/Commands/LoadPortalReference.php'));
    }

    #[Test]
    public function a_build_with_no_approved_database_refuses_to_guess_where_the_views_go(): void
    {
        config(['portal.view_database' => null]);
        $dump = $this->dump();

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('no approved database to build into');

            app(ImportPortalReferenceDumps::class)->load($dump, $dump, true);
        } finally {
            File::delete($dump);
        }
    }

    #[Test]
    public function a_dry_run_previews_the_rebuild_without_dialling_a_server(): void
    {
        $dump = $this->dump();

        try {
            $receipt = app(ImportPortalReferenceDumps::class)->load($dump, $dump, true);
        } finally {
            File::delete($dump);
        }

        $this->assertFalse($receipt['writes']);
        $this->assertSame(['base' => 'myyoujmp_portail', 'view' => 'myyoujmp_portalro'], $receipt['schemas']);
        $this->assertSame(['views' => 1, 'definer_scoped' => 1, 'invoker_scoped' => 1, 'authored' => [], 'unknown' => []], $receipt['rewrite']);
        $this->assertArrayNotHasKey('verified', $receipt, 'nothing was resolved because nothing was loaded');
    }

    #[Test]
    public function one_schema_cannot_carry_both_the_extract_and_the_published_views(): void
    {
        config(['portal.view_database' => 'myyoujmp_portail']);
        $dumps = [$this->dump(), $this->dump()];

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('cannot both be myyoujmp_portail');

            app(ImportPortalReferenceDumps::class)->load($dumps[0], $dumps[1], true);
        } finally {
            File::delete($dumps);
        }
    }

    #[Test]
    public function a_script_that_names_no_base_of_its_own_leaves_the_extract_nowhere_to_go(): void
    {
        $views = (string) tempnam(sys_get_temp_dir(), 'portal-views-');
        File::put($views, 'CREATE OR REPLACE VIEW `academic_sessions` AS'
            .' SELECT `s`.`name` AS `session_code` FROM `academic_sessions` AS `s`;');
        $dump = $this->dump();

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('names no schema of its own');

            app(ImportPortalReferenceDumps::class)->load($dump, $views, true);
        } finally {
            File::delete([$views, $dump]);
        }
    }

    #[Test]
    public function the_server_accounts_the_builder_will_not_replace(): void
    {
        config(['database.connections.mysql.database' => 'myyoujmp_portail']);

        foreach (['mysql', 'information_schema', 'performance_schema', 'sys'] as $reserved) {
            $this->assertRefuses($reserved, 'not a usable portal reference schema name');
        }

        $this->assertRefuses('myyoujmp_portail', 'holds records this application writes');
        $this->assertRefuses('feed` DROP DATABASE `campus', 'not a usable portal reference schema name');

        PortalReferenceSchema::assertDisposable('myyoujmp_portalro');
        $this->addToAssertionCount(1);
    }

    private function assertRefuses(string $schema, string $reason): void
    {
        try {
            PortalReferenceSchema::assertDisposable($schema);
            $this->fail("{$schema} was accepted as a reference schema: {$reason}");
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString($reason, $refusal->getMessage());
        }
    }
}
