<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\ImportPortalReferenceDumps;
use App\Services\Portal\PortalReferenceSchema;
use App\Services\Portal\PortalViewContract;
use App\Services\Portal\PortalViewDdl;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class PortalReferenceLoaderTest extends TestCase
{
    /** The schema the export reads from, which the dump itself names and no setting repeats. */
    private const BASE = 'myyoujmp_portail';

    /** Verbatim from the export, including the CASE with no WHEN that neither engine can parse. */
    private const BROKEN = 'CREATE ALGORITHM=UNDEFINED DEFINER=`myyoujmp`@`localhost` SQL SECURITY DEFINER '
        .'VIEW `staff_role_assignments`  AS SELECT concat(\'ROLE-USR-\',`u`.`id`) AS `assignment_key`, '
        .'concat(\'STF-\',lpad(`u`.`id`,5,\'0\')) AS `staff_code`, CASE `role_code` ELSE `u`.`role` AS `end` END '
        .'FROM `myyoujmp_portail`.`users` AS `u` WHERE `u`.`role` not in (\'applicant\',\'student\')union all '
        .'select concat(\'ROLE-ADV-\',`pca`.`id`) AS `assignment_key`  ;';

    private const SESSIONS = 'CREATE ALGORITHM=UNDEFINED DEFINER=`myyoujmp`@`localhost` SQL SECURITY DEFINER '
        .'VIEW `academic_sessions`  AS SELECT replace(`s`.`name`,\'/\',\'-\') AS `session_code` '
        .'FROM `myyoujmp_portail`.`academic_sessions` AS `s` ;';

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
    public function the_export_names_the_base_it_reads_and_aliases_are_not_schemas(): void
    {
        $this->assertSame([self::BASE], PortalViewDdl::bases(self::SESSIONS."\n".self::BROKEN));
        $this->assertSame([], PortalViewDdl::bases('SELECT `u`.`id` FROM `users` AS `u` WHERE `p`.`id` = 1;'));
    }

    #[Test]
    public function it_drops_the_phantom_definer_and_reads_as_the_caller_instead(): void
    {
        $result = PortalViewDdl::rewrite(self::SESSIONS."\n".self::BROKEN, self::BASE);

        $this->assertStringNotContainsString('myyoujmp`@`localhost', $result['sql']);
        $this->assertStringNotContainsString('DEFINER=', $result['sql']);
        $this->assertStringNotContainsString('SQL SECURITY DEFINER', $result['sql']);
        $this->assertSame(2, substr_count($result['sql'], 'SQL SECURITY INVOKER'));
        $this->assertSame(2, substr_count($result['sql'], 'CREATE OR REPLACE'));
        $this->assertSame(['views' => 2, 'definer_scoped' => 2, 'invoker_scoped' => 2, 'authored' => ['staff_role_assignments'], 'unknown' => []], $result['report']);
    }

    #[Test]
    public function a_published_definition_survives_the_rewrite_untouched(): void
    {
        $result = PortalViewDdl::rewrite(self::SESSIONS, self::BASE);

        $this->assertStringContainsString(
            "CREATE OR REPLACE ALGORITHM=UNDEFINED SQL SECURITY INVOKER VIEW `academic_sessions` AS\n"
            .'SELECT replace(`s`.`name`,\'/\',\'-\') AS `session_code` '
            .'FROM `myyoujmp_portail`.`academic_sessions` AS `s`;',
            $result['sql']
        );
    }

    #[Test]
    public function the_invalid_view_is_replaced_with_the_shape_its_own_stand_in_declares(): void
    {
        $result = PortalViewDdl::rewrite(self::BROKEN, self::BASE);

        $this->assertStringNotContainsString('CASE `role_code` ELSE', $result['sql']);
        $this->assertStringNotContainsString('AS `end`', $result['sql']);
        foreach (PortalViewContract::columns(PortalViewDdl::BROKEN_VIEW) as $column) {
            $this->assertStringContainsString('AS `'.$column.'`', $result['sql'], $column);
        }

        $this->assertStringContainsString('FROM `myyoujmp_portail`.`users`', $result['sql']);
        $this->assertStringContainsString('ROLE-ADV-', $result['sql'], 'the adviser branch is kept as exported');
    }

    #[Test]
    public function both_branches_of_the_authored_view_read_in_one_collation(): void
    {
        $sql = PortalViewDdl::rewrite(self::BROKEN, self::BASE)['sql'];

        // MySQL refuses to read a UNION whose branches disagree on collation (error 1271), and the collation
        // the export was written under is not the one the reference copy's columns carry, so each text column
        // of both branches is stated in the collation the loader creates the schema in.
        foreach (['assignment_key', 'staff_code', 'role_code', 'scope_kind', 'scope_code'] as $column) {
            $this->assertSame(2, substr_count($sql, 'collate '.PortalViewDdl::PIN.' AS `'.$column.'`'), $column);
        }
    }

    #[Test]
    public function a_view_this_contract_has_never_seen_is_left_for_a_human(): void
    {
        $result = PortalViewDdl::rewrite('CREATE ALGORITHM=UNDEFINED DEFINER=`myyoujmp`@`localhost` '
            .'SQL SECURITY DEFINER VIEW `tuition_invoices` AS SELECT 1 AS `x` ;', self::BASE);

        $this->assertStringContainsString('SQL SECURITY DEFINER', $result['sql']);
        $this->assertSame(['views' => 1, 'definer_scoped' => 1, 'invoker_scoped' => 0, 'authored' => [], 'unknown' => ['tuition_invoices']], $result['report']);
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

    /** A two-statement export fragment, enough for the preview path to resolve a dump file. */
    private function dump(): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'portal-dump-');
        File::put($path, PortalReferenceLoaderTest::SESSIONS);

        return $path;
    }
}
