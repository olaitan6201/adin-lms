<?php

namespace App\Services\Portal;

use Illuminate\Support\Facades\DB;

/**
 * One hydration run: the record-level state every portal writer shares.
 *
 * Placing a record follows the rules in {@see PortalHydrationPlacement}. The counters and audit entries
 * collected on the way belong to {@see PortalHydrationLedger}, the records resolved so far — plus the parents
 * the feed reported it would move — to {@see PortalPlacedRecords}, and what the walk itself saw to
 * {@see PortalFeedJournal}. This class is the seam writers use for all four, so no writer reaches into a table
 * the feed has not agreed to own.
 */
final class PortalHydrationRun
{
    private PortalHydrationLedger $ledger;

    private PortalPlacedRecords $placed;

    private PortalHydrationPlacement $placement;

    private PortalFeedJournal $journal;

    public function __construct(bool $writes, ?string $actorId = null)
    {
        $this->ledger = new PortalHydrationLedger($writes, $actorId);
        $this->placed = new PortalPlacedRecords;
        $this->placement = new PortalHydrationPlacement($writes, $this->ledger, $this->placed);
        $this->journal = new PortalFeedJournal($writes, $actorId);
    }

    /**
     * Place one record and return the identifier the feed uses for it from here on.
     *
     * @param  array<string, mixed>  $key  the target's natural key columns
     * @param  array<string, mixed>  $attributes  the columns the feed owns and may change
     * @param  list<string>  $parents  attributes naming a place in the hierarchy, which the feed never moves
     */
    public function place(string $view, string $table, array $key, array $attributes = [], array $parents = []): ?string
    {
        $id = $this->placement->place($view, $table, $key, $attributes, $parents);
        if ($id !== null) {
            $this->journal->target($view, $table, $id);
        }

        return $id;
    }

    /**
     * The record a portal reference names, whether the feed or an officer placed it.
     *
     * @param  array<string, mixed>  $key
     */
    public function id(string $table, array $key): ?string
    {
        $slot = PortalHydrationValues::slot($table, $key);
        if ($this->placed->holds($slot)) {
            return $this->placed->id($slot);
        }

        $stored = PortalHydrationValues::provisional($key)
            ? null
            : DB::table($table)->where($key)->value('id');

        return $stored === null ? null : $this->placed->remember($slot, (string) $stored, []);
    }

    /**
     * The values this run published for a record it placed, which is how the curriculum pass repeats the
     * title the catalogue pass read rather than asking the portal for the course a second time.
     *
     * @param  array<string, mixed>  $key
     * @return array<string, mixed>
     */
    public function written(string $table, array $key): array
    {
        return $this->placed->attributes(PortalHydrationValues::slot($table, $key));
    }

    /**
     * Whether the feed reported it would move this parent and left it as the desk had it. A child checked
     * against that column is checked against a shape the feed never wrote, so a writer stops at it.
     *
     * @param  array<string, mixed>  $key
     */
    public function disputed(string $table, array $key, string $field): bool
    {
        return $this->placed->holdsField(PortalHydrationValues::slot($table, $key), $field);
    }

    public function refuse(string $reason): void
    {
        $this->ledger->refuse($reason);
    }

    /** Seal one target table once its writer has finished, so the trail says when the feed last moved it. */
    public function record(string $table): void
    {
        $this->ledger->reconcile($table);
    }

    /** The counters, reported rows and audit entries so far, which is what a receipt is made of. */
    public function ledger(): PortalHydrationLedger
    {
        return $this->ledger;
    }

    /**
     * Where the walk reports the rows it accepted, so a receipt line is written in the same transaction as the
     * register row beside it. Only {@see PortalViewFeed} opens and seals it; writers place records and the
     * journal notices them through {@see self::place()}.
     */
    public function journal(): PortalFeedJournal
    {
        return $this->journal;
    }
}
