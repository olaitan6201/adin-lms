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
 * installation with no portal configured is a normal state, not a fatal one.
 */
final class PortalReader
{
    /** Rows a hydration writer takes at a time, which keeps one target table per transaction. */
    public const BATCH = 200;

    public function connectionName(): string
    {
        return (string) config('portal.connection', 'portal');
    }

    public function enabled(): bool
    {
        return (bool) config('portal.enabled');
    }

    public function available(): bool
    {
        return $this->enabled() && $this->configured();
    }

    public function reasonUnavailable(): string
    {
        if (! $this->enabled()) {
            return 'the portal feed is not enabled (set PORTAL_FEED_ENABLED=true)';
        }

        $connection = config("database.connections.{$this->connectionName()}");
        if (! is_array($connection)) {
            return "the portal connection \"{$this->connectionName()}\" is not defined";
        }

        if (! filled($connection['database'] ?? null)) {
            return "the portal connection \"{$this->connectionName()}\" has no database (set PORTAL_DATABASE)";
        }

        if (! $this->hasAccount($connection)) {
            return "the portal connection \"{$this->connectionName()}\" has no username (set PORTAL_USERNAME)";
        }

        return 'the portal feed is ready';
    }

    public function assertAvailable(): void
    {
        if (! $this->available()) {
            throw new RuntimeException('Cannot read the academic portal feed because '.$this->reasonUnavailable().'.');
        }
    }

    public function connection(): ConnectionInterface
    {
        return DB::connection($this->connectionName());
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

    private function configured(): bool
    {
        $connection = config("database.connections.{$this->connectionName()}");

        return is_array($connection)
            && filled($connection['database'] ?? null)
            && $this->hasAccount($connection);
    }

    /**
     * A file-backed reference needs no account. Anything server-backed does, and an empty username would
     * otherwise fall through to whatever default the driver happens to try.
     *
     * @param  array<string, mixed>  $connection
     */
    private function hasAccount(array $connection): bool
    {
        return ($connection['driver'] ?? null) === 'sqlite' || filled($connection['username'] ?? null);
    }

    private function select(string $view): Builder
    {
        $this->assertAvailable();
        $columns = PortalViewContract::columns($view);

        return $this->connection()->query()
            ->from($view)
            ->select($columns)
            ->orderBy(PortalViewContract::TAIL[0])
            ->orderBy($columns[0]);
    }
}
