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
 * the feed has not agreed to own. A value a typed column must hold is weighed by {@see PortalValueShapes} on the
 * run's behalf, which is what lets a writer either place a row or report it rather than coercing text into a
 * column its readers take for a number or a day.
 */
final class PortalHydrationRun
{
    private PortalHydrationLedger $ledger;

    private PortalPlacedRecords $placed;

    private PortalHydrationPlacement $placement;

    private PortalFeedJournal $journal;

    private PortalValueShapes $shapes;

    public function __construct(bool $writes, ?string $actorId = null)
    {
        $this->ledger = new PortalHydrationLedger($writes, $actorId);
        $this->placed = new PortalPlacedRecords;
        $this->placement = new PortalHydrationPlacement($writes, $this->ledger, $this->placed);
        $this->journal = new PortalFeedJournal($writes, $actorId);
        $this->shapes = new PortalValueShapes($this->ledger);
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

    /**
     * A whole number the row publishes for a column that must hold one, or nothing once the row is reported.
     *
     * @see PortalValueShapes::whole()
     */
    public function whole(PortalRow $row, string $column): ?int
    {
        return $this->shapes->whole($row, $column);
    }

    /**
     * The dates a row publishes, as the two columns a register holds its span in.
     *
     * @see PortalValueShapes::span()
     *
     * @return array<string, string>|null
     */
    public function span(PortalRow $row, string $start, string $end): ?array
    {
        return $this->shapes->span($row, $start, $end);
    }

    /**
     * The units a row publishes for a decimal column, or nothing once the row is reported.
     *
     * @see PortalValueShapes::units()
     */
    public function units(PortalRow $row, string $column): ?string
    {
        return $this->shapes->units($row, $column);
    }

    public function refuse(string $reason): void
    {
        $this->ledger->refuse($reason);
    }

    /**
     * What this run holds right now, so a batch can be attempted again from where it began.
     */
    public function standing(): PortalBatchStanding
    {
        return new PortalBatchStanding($this->placed->standing(), $this->ledger->standing());
    }

    /**
     * Take the run back to a standing it noted before a batch, and forget the receipt lines the rolled-back
     * attempt buffered without writing them. Only {@see PortalViewFeed} calls this, at the head of every attempt,
     * because the attempt rather than the batch is the unit this state belongs to: a deadlock rolls the database
     * back and runs the same closure again, and a retry built on what the failed attempt remembered receipts
     * records its own rollback deleted.
     */
    public function return_to(PortalBatchStanding $standing): void
    {
        $this->placed->return_to($standing->records);
        $this->ledger->return_to($standing->counters);
        $this->journal->discard();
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
     * register row beside it. Only {@see PortalViewFeed} opens and seals it: a record the feed places is noticed
     * through {@see self::place()}, one a collaborator wrote through {@see PortalFeedJournal::attest()}.
     */
    public function journal(): PortalFeedJournal
    {
        return $this->journal;
    }
}
