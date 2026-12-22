<?php

namespace App\Services\Portal;

use Generator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use PDOException;
use RuntimeException;

/**
 * The only way into the institutional e-portal feed.
 *
 * Reads go to a second named connection so portal credentials can never reach the LMS database, and
 * every table and column slot is filled from PortalViewContract rather than from a caller. Selections
 * are explicit and parameters are bound: nothing here composes SQL out of portal-supplied text.
 *
 * A walk reads a view in pages that resume from the row it last reached, under one source snapshot sealed by
 * the reads taken either side of it. {@see PortalKeyset} and {@see PortalSnapshot} say why a counted window is
 * not a walk and what a seal can and cannot prove.
 *
 * Availability is decided at use time. Config must build on every request under config:cache, so an
 * installation with no portal configured is a normal state, not a fatal one. {@see PortalFeedBoundary}
 * answers for the whole configured shape, and no handle to the underlying connection escapes this class:
 * a caller that could dial the portal directly could also name a table the contract never published.
 */
final class PortalReader
{
    /** Rows a hydration writer takes at a time, which keeps one target table per transaction. */
    public const BATCH = 200;

    public function connectionName(): string
    {
        return PortalFeedBoundary::connectionName();
    }

    public function available(): bool
    {
        return PortalFeedBoundary::violation() === null;
    }

    public function reasonUnavailable(): string
    {
        return PortalFeedBoundary::violation() ?? 'the portal feed is ready';
    }

    public function assertAvailable(): void
    {
        if (! $this->available()) {
            throw new RuntimeException('Cannot read the academic portal feed because '.$this->reasonUnavailable().'.');
        }
    }

    /**
     * The whole published view, oldest replay first, ties broken on the complete identifier.
     *
     * @return Generator<int, PortalRow>
     */
    public function rows(string $view): Generator
    {
        foreach ($this->select($view)->cursor() as $attributes) {
            yield PortalRow::from($view, (array) $attributes);
        }
    }

    /** Every row the portal publishes for a view, including one the walk cannot resume past. */
    public function count(string $view): int
    {
        return $this->base($view)->count();
    }

    /**
     * One published view read under a single source snapshot, and the same view as it stands once that read
     * is closed. The pair is what a caller needs: a walk pinned to the first seal reports a publisher that moved
     * beneath it by disagreeing with the second, because source reads and local writes cannot commit together.
     *
     * @param  callable(PortalSnapshot, Generator<int, list<PortalRow>>): void  $consume  the seal taken inside
     *                                                                                    the read transaction, then the pages a caller may walk under it
     * @return array{0: PortalSnapshot, 1: PortalSnapshot}
     */
    public function snapshot(string $view, callable $consume): array
    {
        return [$this->reading($view, $consume), $this->marker($view)];
    }

    /**
     * The view walked in source-revision order, oldest replay first, $size rows at a time, each page resumed
     * from the last row of the one before it rather than counted past the rows already read.
     *
     * @return Generator<int, list<PortalRow>>
     */
    public function batches(string $view, int $size = self::BATCH): Generator
    {
        $seen = null;
        while (true) {
            $page = $this->page($view, $size, $seen);
            if ($page === []) {
                return;
            }

            yield $page;
            $seen = $page[count($page) - 1];
        }
    }

    /**
     * @param  callable(PortalSnapshot, Generator<int, list<PortalRow>>): void  $consume
     */
    private function reading(string $view, callable $consume): PortalSnapshot
    {
        $this->assertAvailable();

        $connection = $this->connection();
        $this->opening($connection);

        try {
            $opened = $this->marker($view);
            $consume($opened, $this->batches($view));
        } finally {
            $connection->rollBack();
        }

        return $opened;
    }

    /**
     * Begin the walk's read transaction and raise it to one snapshot of the engine, which its default may not give it.
     *
     * A host that is down and a port nobody listens on fail at this open rather than as a query, and the error they
     * raise carries no connection name — so the refusal is translated here, by the only class that dials the portal.
     */
    private function opening(ConnectionInterface $connection): void
    {
        try {
            $connection->beginTransaction();
        } catch (PDOException $refused) {
            throw new PortalFeedUnreadable($this->connectionName(), $refused->getMessage(), $refused);
        }

        $statement = PortalSourceSnapshot::statement($connection->getDriverName());
        if ($statement !== null) {
            $connection->statement($statement);
        }
    }

    /** The view as it stands to a read taken now: what it publishes, what a walk resumes from, the replay counter. */
    private function marker(string $view): PortalSnapshot
    {
        $seal = PortalKeyset::resumable($this->base($view), $view)
            ->selectRaw('count(*) as orderable, max('.PortalViewContract::TAIL[0].') as revision')
            ->first();

        return new PortalSnapshot(
            $view,
            $this->count($view),
            (int) ($seal->orderable ?? 0),
            (int) ($seal->revision ?? 0),
        );
    }

    /**
     * The next $size rows of the view, or its first $size rows when $seen is the walk's own beginning.
     *
     * @return list<PortalRow>
     */
    private function page(string $view, int $size, ?PortalRow $seen): array
    {
        $query = PortalKeyset::orderable($this->select($view), $view);
        if ($seen !== null) {
            PortalKeyset::after($query, $seen);
        }

        $rows = [];
        foreach ($query->limit($size)->get() as $attributes) {
            $rows[] = PortalRow::from($view, (array) $attributes);
        }

        return $rows;
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->connectionName());
    }

    /** A query for one published view, its identifiers taken from the contract and nowhere else. */
    private function base(string $view): Builder
    {
        $this->assertAvailable();

        return $this->connection()->query()->from(PortalViewContract::assertKnown($view));
    }

    private function select(string $view): Builder
    {
        return PortalKeyset::order($this->base($view)->select(PortalViewContract::columns($view)), $view);
    }
}
