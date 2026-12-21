<?php

namespace App\Services\Portal;

/**
 * The statement that turns a portal read transaction into one snapshot of the published views.
 *
 * A walk pages through a view under the seal it took at the start, so every page has to answer from that one
 * snapshot or the seals describe a load that never happened. PostgreSQL takes a fresh snapshot for each statement
 * at its default isolation, which lets a publisher committing mid-load move rows past the walk and add rows it
 * never reaches. The statement below pins the whole transaction to one snapshot and marks it read-only, so a write
 * reaching the feed connection is refused by the server rather than attempted against the portal's own schema.
 *
 * MySQL and MariaDB need no statement: InnoDB's default isolation already holds one snapshot from a transaction's
 * first read, and the published views are read at that default. SQLite, which stands the views up for the ordinary
 * suite, has no isolation level to set, and a file-backed copy cannot move underneath a reader anyway.
 *
 * The statement only works on a transaction that has read nothing yet, so a reader sends it as it opens the walk.
 */
final class PortalSourceSnapshot
{
    /** One snapshot for the whole transaction, and no writes inside it. */
    private const PGSQL = 'set transaction isolation level repeatable read, read only';

    /**
     * The statement a driver wants before its first read, or null when its default already answers one.
     */
    public static function statement(string $driver): ?string
    {
        return match ($driver) {
            'pgsql', 'postgresql' => self::PGSQL,
            default => null,
        };
    }
}
