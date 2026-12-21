<?php

namespace Tests\Unit;

use App\Services\Portal\PortalSourceSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Which engines are told to hold one snapshot, and which already do.
 *
 * A sentence the engine cannot parse ends every later read, so the mapping is weighed here: a driver missing from
 * it keeps its default behaviour, and the seal the walk takes afterwards is what reports a publisher that moved.
 */
final class PortalSourceSnapshotTest extends TestCase
{
    #[Test]
    public function postgres_is_raised_to_one_snapshot_for_the_transaction(): void
    {
        foreach (['pgsql', 'postgresql'] as $driver) {
            $statement = PortalSourceSnapshot::statement($driver);
            $this->assertIsString($statement, $driver.' is told to hold one snapshot.');
            $this->assertStringContainsString('isolation level repeatable read', $statement);
        }
    }

    #[Test]
    public function an_engine_that_already_holds_one_snapshot_is_left_alone(): void
    {
        // InnoDB reads one snapshot per transaction at its default isolation, and MariaDB inherits that. SQLite,
        // which the ordinary suite stands the published views up on, has no isolation level to be told.
        foreach (['mysql', 'mariadb', 'sqlite'] as $driver) {
            $this->assertNull(PortalSourceSnapshot::statement($driver), $driver.' needs no statement.');
        }
    }
}
