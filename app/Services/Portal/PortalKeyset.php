<?php

namespace App\Services\Portal;

use Illuminate\Database\Query\Builder;

/**
 * The order a hydration walk pages on, and the condition that continues it from where it got to.
 *
 * Counting past the rows already read is not a walk. A publisher that writes mid-load moves the window under
 * the reader, so one row is read twice and another is passed over, and nothing in the receipt says which.
 * Continuing from the last row actually read — the revision tail first, then every column that identifies the
 * record — makes the next page depend on the data rather than on how many rows happened to sit in front of it.
 *
 * SQL has no tuple comparison, so the continuation is written out in row-major form: a higher revision always
 * follows, and inside one revision the identifying columns decide in turn, each one preceded by the equality
 * of the columns above it. A view keyed on two columns needs both halves, which is why the order comes from
 * {@see PortalViewContract::keyColumns()} rather than the leading exported column.
 *
 * Every text column the walk weighs is weighed in one named collation, because the published views are not the
 * only thing that decides the comparison and a mixed export otherwise refuses the walk outright. See {@see self::PIN}.
 */
final class PortalKeyset
{
    /**
     * The collation every published text column is weighed in, on the engines that have text collations.
     *
     * A View DB is free to derive its columns under more than one collation — the institutional export holds
     * `utf8mb4_unicode_ci` and `utf8mb4_0900_ai_ci` side by side — and a server refuses any comparison of such a
     * column against a bound value whenever the connection names a third. Naming the collation on our own side of
     * the comparison settles it without asking the publisher to repair the export or the operator to align a
     * connection variable, and binary order is the one collation both families can be read in. The walk's order
     * comes from {@see self::order()}, so the pages and the filter that continues them always agree.
     */
    public const PIN = 'utf8mb4_bin';

    /**
     * The published rows in walk order, oldest replay first, ties broken on the whole identifier.
     *
     * The filter is the other half of resumability, which {@see self::resumable()} carries: a walk that read a row
     * it cannot continue from would either stop or restart from its own beginning. Such a row is left out of the
     * paged read and reported by {@see PortalSnapshot::gaps()}, never quietly.
     */
    public static function orderable(Builder $query, string $view): Builder
    {
        return self::order(self::resumable($query, $view), $view);
    }

    /**
     * Keep only the rows that carry a complete identifier, which is the part of the view a paged walk covers.
     * Counted on its own it is what a seal compares the rows a walk reached against, and a count needs no order:
     * an engine that checks its grouping refuses a query ordered by a column it is aggregating over.
     */
    public static function resumable(Builder $query, string $view): Builder
    {
        return $query->whereRaw(self::resumeTest($query, $view));
    }

    /**
     * The same sentence as a filter the walk cannot skip, so a seal counting the resumable part of a view weighs
     * exactly the rows its pages can reach. Column names come from the published contract and never from the feed.
     *
     * The replay counter belongs to the sentence because the pages are resumed from it: {@see PortalRow::revision()}
     * refuses a row that carries no counter, so a view that published one would stop the load part way through it
     * rather than leave it for a person. It is weighed as a presence and not as a non-empty string because the
     * publisher projects a number, and an engine that types its comparisons refuses to weigh one against text.
     */
    public static function resumeTest(Builder $query, string $view): string
    {
        $complete = [];
        foreach (PortalViewContract::keyColumns($view) as $column) {
            $complete[] = self::text($query, $column)." <> ''";
        }

        $complete[] = PortalViewContract::TAIL[0].' is not null';

        return implode(' and ', $complete);
    }

    /** The view's own ordering, which a plain read uses so two passes over it agree. */
    public static function order(Builder $query, string $view): Builder
    {
        $query->orderBy(PortalViewContract::TAIL[0]);
        foreach (PortalViewContract::keyColumns($view) as $column) {
            $query->orderByRaw(self::text($query, $column));
        }

        return $query;
    }

    /** Keep only the rows that come strictly after $seen in {@see self::order()}'s order. */
    public static function after(Builder $query, PortalRow $seen): Builder
    {
        $revision = $seen->revision();
        $key = [];
        foreach (PortalViewContract::keyColumns($seen->view) as $column) {
            $key[$column] = $seen->required($column);
        }

        return $query->where(function (Builder $ahead) use ($revision, $key): void {
            $ahead->where(PortalViewContract::TAIL[0], '>', $revision);

            $held = [];
            foreach ($key as $column => $value) {
                $ahead->orWhere(function (Builder $tie) use ($revision, $held, $column, $value): void {
                    $tie->where(PortalViewContract::TAIL[0], '=', $revision);
                    foreach ($held as $before => $same) {
                        $tie->whereRaw(self::text($tie, $before).' = ?', [$same]);
                    }

                    $tie->whereRaw(self::text($tie, $column).' > ?', [$value]);
                });

                $held[$column] = $value;
            }
        });
    }

    /**
     * The column as the walk weighs it: pinned to one collation where the engine distinguishes them, and plain
     * where it does not, so the same sentence stays speakable on every host the feed is read from.
     */
    private static function text(Builder $query, string $column): string
    {
        if (! in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $column;
        }

        return $column.' collate '.self::PIN;
    }
}
