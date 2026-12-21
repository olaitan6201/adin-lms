<?php

namespace App\Services\Portal;

use Generator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The only way into the institutional e-portal feed.
 *
 * Reads go to a second named connection so portal credentials can never reach the LMS database, and
 * every table and column slot is filled from PortalViewContract rather than from a caller. Selections
 * are explicit and parameters are bound: nothing here composes SQL out of portal-supplied text.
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

    public function count(string $view): int
    {
        return $this->select($view)->count();
    }

    /**
     * @return Generator<int, PortalRow>
     */
    public function rows(string $view): Generator
    {
        foreach ($this->select($view)->cursor() as $attributes) {
            yield PortalRow::from($view, (array) $attributes);
        }
    }

    /**
     * The view walked in source-revision order, oldest replay first, $size rows at a time. The natural
     * key breaks a revision tie so a paged walk can neither skip nor repeat a row.
     *
     * @return Generator<int, list<PortalRow>>
     */
    public function batches(string $view, int $size = self::BATCH): Generator
    {
        $offset = 0;
        while (true) {
            $page = $this->take($view, $size, $offset);
            if ($page === []) {
                return;
            }

            yield $page;
            $offset += $size;
        }
    }

    /**
     * @return list<PortalRow>
     */
    public function take(string $view, int $size, int $offset = 0): array
    {
        $rows = [];
        foreach ($this->select($view)->limit($size)->offset($offset)->get() as $attributes) {
            $rows[] = PortalRow::from($view, (array) $attributes);
        }

        return $rows;
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->connectionName());
    }

    private function select(string $view): Builder
    {
        $this->assertAvailable();
        $query = $this->connection()->query()
            ->from($view)
            ->select(PortalViewContract::columns($view))
            ->orderBy(PortalViewContract::TAIL[0]);

        // Every identifying column breaks the tie, not just the first: two learner-offering pairs published
        // under one revision are one order apart only when both halves of their key are read.
        foreach (PortalViewContract::keyColumns($view) as $column) {
            $query->orderBy($column);
        }

        return $query;
    }
}
