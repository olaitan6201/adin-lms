<?php

namespace App\Services\Portal;

/**
 * The values a typed column must hold, weighed against what the row publishes.
 *
 * Each method here answers the same question about a different column shape: can the text the portal sent reach
 * the column its readers take for a number, an amount or a day, and if not, what does the officer need to be
 * told? A writer that coerced the value instead would place a semester at position 0 of its session and a level at
 * the bottom of its programme, and prose in a units column is rejected by one engine and rounded by another. Either
 * way the register would hold a shape the feed invented rather than one the institution published, so each method
 * either returns the value or names the row and reports it through {@see PortalHydrationLedger::refuse()}, which is
 * how a load comes back with a refusal counted beside its rows rather than a record nobody can explain.
 *
 * {@see PortalHydrationRun} holds one of these and passes it the run's ledger, so a writer weighs a value through
 * the same seam it places records through and never reaches for a reason string of its own.
 */
final class PortalValueShapes
{
    public function __construct(private readonly PortalHydrationLedger $ledger) {}

    /**
     * A whole number the row publishes, or nothing once the row is reported. A number the portal left out has the
     * same consequence as prose: there is nothing to place the row on, and the register keeps the order it has.
     */
    public function whole(PortalRow $row, string $column): ?int
    {
        $value = $this->held($row, $column, 'a whole number', static fn (string $text): bool => ctype_digit($text));

        return $value === null ? null : (int) $value;
    }

    /**
     * The units a row publishes, as the text a units column keeps.
     * {@see PortalHydrationValues::isUnits()} says why prose and an over-long fraction cannot be kept.
     */
    public function units(PortalRow $row, string $column): ?string
    {
        return $this->held($row, $column, 'an amount of units', static fn (string $text): bool => PortalHydrationValues::isUnits($text));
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
                $this->ledger->refuse($row->label().': the portal publishes '.$value.' where '.$column.' should hold a date.');

                return null;
            }

            $span[$column] = $value;
        }

        return $span;
    }

    /**
     * One published value against the shape its column keeps, reported under whichever half failed.
     *
     * @param  callable(string): bool  $holds  whether this text reaches the column unchanged
     */
    private function held(PortalRow $row, string $column, string $shape, callable $holds): ?string
    {
        $value = $row->optional($column);
        if ($value === null) {
            $this->ledger->refuse($row->label().': the portal publishes no '.$column.', so the row is left unplaced.');

            return null;
        }

        if (! $holds($value)) {
            $this->ledger->refuse($row->label().': the portal publishes '.$value.' where '.$column.' should hold '.$shape.'.');

            return null;
        }

        return $value;
    }
}
