<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalViewContract;
use App\Services\Portal\PortalViewDdl;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PortalReferenceExport;
use Tests\TestCase;

/**
 * What the published view section is turned into before it is replayed, and what is deliberately left alone.
 *
 * The rewrite is the only step between an extract a database dumped about itself and a schema this installation
 * reads, so it is judged on both halves: the definer an exported server carried must not survive into a copy
 * another account loads, and a definition the contract already knows must not be edited into something the
 * portal did not publish. A view nobody has described is left exactly as it arrived, since a guess at a shape is
 * how a feed ends up reading a column the institution never exported.
 */
final class PortalViewRewriteTest extends TestCase
{
    use PortalReferenceExport;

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
}
