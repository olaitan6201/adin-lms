<?php

namespace Tests\Unit;

use App\Services\Portal\PortalSourceSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Which engines are told to hold one snapshot, what they are told, and when the sentence can still take effect.
 *
 * A sentence the engine cannot parse ends every later read, so the mapping is weighed here: a driver missing from
 * it keeps its default behaviour, and the seal the walk takes afterwards is what reports a publisher that moved.
 */
final class PortalSourceSnapshotTest extends TestCase
{
    #[Test]
    public function postgres_is_raised_to_one_snapshot_for_the_transaction_it_is_inside(): void
    {
        foreach (['pgsql', 'postgresql'] as $driver) {
            $this->assertNull(PortalSourceSnapshot::before($driver), $driver.' has nothing to say ahead of its open.');
            $statement = PortalSourceSnapshot::after($driver);
            $this->assertIsString($statement, $driver.' is told to hold one snapshot.');
            $this->assertStringContainsString('isolation level repeatable read', $statement);
            $this->assertStringContainsString('read only', $statement);
        }
    }

    #[Test]
    public function mysql_is_told_to_hold_one_snapshot_before_the_transaction_opens(): void
    {
        // A driver-level BEGIN carries no clause, and MySQL reads SET TRANSACTION as a instruction for the next
        // transaction rather than the one already open. The sentence therefore has to precede the open, and names
        // the snapshot InnoDB gives by default so a changed server setting cannot quietly take it back.
        foreach (['mysql', 'mariadb'] as $driver) {
            $statement = PortalSourceSnapshot::before($driver);
            $this->assertIsString($statement, $driver.' is told to hold one snapshot.');
            $this->assertStringContainsString('isolation level repeatable read', strtolower($statement));
            $this->assertNull(PortalSourceSnapshot::after($driver), $driver.' has no sentence to speak inside its open.');
        }
    }

    #[Test]
    public function an_engine_with_no_isolation_level_to_set_is_left_alone(): void
    {
        // SQLite, which the ordinary suite stands the published views up on, has no isolation level to be told,
        // and a file-backed copy cannot move underneath a reader anyway.
        $this->assertNull(PortalSourceSnapshot::before('sqlite'), 'sqlite has no sentence ahead of its open.');
        $this->assertNull(PortalSourceSnapshot::after('sqlite'), 'sqlite has no sentence inside its open.');
    }
}
