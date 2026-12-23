<?php

namespace App\Services\Portal;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDOException;
use Throwable;

/**
 * One read transaction of the portal feed, opened as a single snapshot and closed whatever the read did.
 *
 * The seals a walk files describe a snapshot the engine held for the whole read, so the transaction has to exist
 * before the first count is taken and has to end when the walk ends. Two failures break that promise quietly. An
 * open that dies partway — a host that refuses the connection, a sentence the account may not speak — leaves the
 * handle inside nothing, so the close must not complain about a rollback that was never owed. A read that throws
 * half-way through its pages would otherwise leave the transaction open on a pooled handle, pinning the publisher's
 * snapshot for every later walk in the same process.
 *
 * The handle is the reader's own connection, named by the caller: nothing here chooses a table or a view, so the
 * seam that decides what is read stays in {@see PortalReader}.
 */
final class PortalReadTransaction
{
    /** What to tell an operator when the server refuses the walk's comparisons: the setting, and the export item behind it. */
    private const string COLLATIONS = 'the View DB publishes its text columns under more than one collation and this connection was told to use another, so the server refuses the walk\'s comparisons; set PORTAL_DB_COLLATION to the collation the published views share, or have the publisher export one (handoff item P1).';

    /**
     * Run $read inside one pinned snapshot of the feed, with the transaction closed afterwards either way.
     *
     * @template TResponse
     *
     * @param  callable(): TResponse  $read
     * @return TResponse
     */
    public static function run(string $connectionName, callable $read): mixed
    {
        $connection = DB::connection($connectionName);

        try {
            self::opening($connection, $connectionName);

            return self::reading($read, $connectionName);
        } finally {
            self::release($connection, $connectionName);
        }
    }

    /**
     * Open the read and raise it to one snapshot of the engine, which its default may not promise it.
     *
     * A host that is down and a port nobody listens on fail at this open rather than as a query, and the error they
     * raise carries no connection name — so the refusal is translated here, by the seam that knows whose open it is.
     */
    private static function opening(ConnectionInterface $connection, string $connectionName): void
    {
        try {
            self::speaking($connection, PortalSourceSnapshot::before($connection->getDriverName()));
            $connection->beginTransaction();
            self::speaking($connection, PortalSourceSnapshot::after($connection->getDriverName()));
        } catch (PDOException|QueryException $refused) {
            throw new PortalFeedUnreadable($connectionName, $refused->getMessage(), $refused);
        }
    }

    /**
     * The walk's own read, with a collation the connection cannot serve raised as the feed being unreadable.
     *
     * The published views hold their text columns under more than one collation until handoff item P1 lands, and a
     * server refuses any comparison of such a column against a literal under a third — while the same column orders,
     * null-tests and reads happily. Every one of the feed's comparisons is a walk's own sentence, so the failure is
     * the shape of the connection rather than a row the portal sent badly, and it names the setting to change or the
     * export to ask about instead of leaving a driver's code for a person to interpret.
     *
     * @template TResponse
     *
     * @param  callable(): TResponse  $read
     * @return TResponse
     */
    private static function reading(callable $read, string $connectionName): mixed
    {
        try {
            return $read();
        } catch (QueryException $refused) {
            if (! self::mismatched($refused)) {
                throw $refused;
            }

            throw new PortalFeedUnreadable($connectionName, self::COLLATIONS, $refused);
        }
    }

    /** Whether the server refused a comparison over text collations rather than anything the walk can fix. */
    private static function mismatched(QueryException $refused): bool
    {
        return str_contains($refused->getMessage(), 'Illegal mix of collations');
    }

    /** Say the engine's sentence for one snapshot, on the engines that have one to hear. */
    private static function speaking(ConnectionInterface $connection, ?string $statement): void
    {
        if ($statement !== null) {
            $connection->statement($statement);
        }
    }

    /**
     * End the read transaction if one was opened, and drop the handle when even that cannot be spoken.
     *
     * A connection that died mid-walk refuses the rollback, and the refusal would replace the failure an operator
     * needs to read. Purging leaves the next walk dialling the feed afresh rather than inheriting a dead socket.
     */
    private static function release(ConnectionInterface $connection, string $connectionName): void
    {
        try {
            if ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }
        } catch (Throwable) {
            DB::purge($connectionName);
        }
    }
}
