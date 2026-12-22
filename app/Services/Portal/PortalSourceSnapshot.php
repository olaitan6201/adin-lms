<?php

namespace App\Services\Portal;

/**
 * The sentences that turn a portal read transaction into one snapshot of the published views.
 *
 * A walk pages through a view under the seal it took at the start, so every page has to answer from that one
 * snapshot or the seals describe a load that never happened. PostgreSQL takes a fresh snapshot for each statement
 * at its default isolation, which lets a publisher committing mid-load move rows past the walk and add rows it
 * never reaches. The sentence below pins the whole transaction to one snapshot and marks it read-only, so a write
 * reaching the feed connection is refused by the server rather than attempted against the portal's own schema.
 *
 * MySQL and MariaDB hold one snapshot per transaction at their default isolation already, so the walk does not
 * change what they read; the sentence sent ahead of the open says the feed intends that snapshot out loud rather
 * than leaving it to a server setting an operator can change. It has to precede the open because a driver-level
 * BEGIN has no clause to carry it, and an isolation named after BEGIN would describe the transaction after this
 * one. SQLite, which stands the views up for the ordinary suite, has no isolation level to set, and a file-backed
 * copy cannot move underneath a reader anyway.
 *
 * A sentence only works on a transaction that has read nothing yet, so both halves are sent as the walk opens.
 */
final class PortalSourceSnapshot
{
    /** One snapshot for the whole transaction, and no writes inside it. */
    private const PGSQL = 'set transaction isolation level repeatable read, read only';

    /** The snapshot InnoDB already gives a transaction, named so a changed server default cannot take it back. */
    private const MYSQL = 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ';

    /** The sentence a driver wants on the transaction it is about to open, or null when it has none. */
    public static function before(string $driver): ?string
    {
        return match ($driver) {
            'mysql', 'mariadb' => self::MYSQL,
            default => null,
        };
    }

    /**
     * The sentence a driver wants once its transaction is open, or null when its default already answers one.
     */
    public static function after(string $driver): ?string
    {
        return match ($driver) {
            'pgsql', 'postgresql' => self::PGSQL,
            default => null,
        };
    }
}
