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
 * the feed has not agreed to own. The values a typed column must hold are weighed here as well, which is what
 * lets a writer either place a row or report it rather than coercing text into a column its readers take for a
 * number or a day.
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

    /**
     * A whole number the row publishes, or nothing once the row is reported. Text read as a number would place a
     * semester at position 0 of its session and a level at the bottom of its programme, which is a shape the feed
     * invented rather than one the institution published, so the row is refused and the register keeps its order.
     * The two columns weighed here belong to a row's natural key, so a number the portal left out has the same
     * consequence: there is nothing to place.
     */
    public function whole(PortalRow $row, string $column): ?int
    {
        $value = $row->optional($column);
        if ($value === null) {
            $this->refuse($row->label().': the portal publishes no '.$column.', so the row is left unplaced.');

            return null;
        }

        if (! ctype_digit($value)) {
            $this->refuse($row->label().': the portal publishes '.$value.' where '.$column.' should hold a whole number.');

            return null;
        }

        return (int) $value;
    }

    /**
     * The dates a row publishes, as the two columns a register holds its span in, or nothing when the row leaves
     * one side of the pair unanswered. {@see PortalHydrationValues::isMoment()} says why a value that is not a day
     * cannot be kept. Absence is reported by the writer rather than here: the window is scheduling policy the
     * institution may not have settled, and the registers already hold the dates an officer set beside it.
     *
     * @return array<string, string>|null
     */
    public function span(PortalRow $row, string $start, string $end): ?array
    {
        $span = [];
        foreach ([$start, $end] as $column) {
            $value = $row->optional($column);
            if ($value === null) {
                return null;
            }

            if (! PortalHydrationValues::isMoment($value)) {
                $this->refuse($row->label().': the portal publishes '.$value.' where '.$column.' should hold a date.');

                return null;
            }

            $span[$column] = $value;
        }

        return $span;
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
