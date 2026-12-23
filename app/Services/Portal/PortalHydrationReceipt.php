<?php

namespace App\Services\Portal;

use App\Enums\PortalFeedOutcome;

/**
 * What one hydration run did, in the shape an operator reads at a terminal.
 *
 * The ledger counts per target table rather than globally, because a receipt that says "41 records" hides whether
 * those were 41 new offerings or 41 renamed faculties. This adds the three facts only the run itself knows — that
 * it wrote nothing, how far into the pipeline it was asked to go, and whether each walk carried the view it read to
 * its end — so a short count can be told apart from a register that was genuinely already current.
 */
final class PortalHydrationReceipt
{
    /** Refusals named in full before the rest are counted, which keeps a long reject list readable rather than endless. */
    private const int NAMED = 12;

    private function __construct(
        private readonly PortalHydrationLedger $ledger,
        private readonly bool $preview,
        private readonly ?string $through,
        private readonly ?int $limit,
    ) {}

    public static function read(PortalHydrationLedger $ledger, bool $preview, ?string $through, ?int $limit): self
    {
        return new self($ledger, $preview, $through, $limit);
    }

    public function headline(): string
    {
        if ($this->preview) {
            return 'Portal feed previewed: no row was written.';
        }

        $short = $this->short();
        if ($short === []) {
            return 'Portal feed loaded: every view it walked finished.';
        }

        return 'Portal feed loaded in part: '.implode(', ', $short).' did not carry the whole view it read.';
    }

    /**
     * The walks that sealed short of the rows the portal publishes. A load stopped after one pass is not among
     * them — the scope clause says where the operator asked it to stop — but a capped or gap-reported read is,
     * because its counters otherwise print as a finished population. A walk that sealed as anything other than
     * partial names itself, since it is a different thing to fix than a read that stopped at the cap. The command
     * reads this to decide a strict run's exit code, which is the only thing a short walk can fail.
     *
     * @return list<string>
     */
    public function short(): array
    {
        $short = [];
        foreach ($this->ledger->outcomes() as $view => $outcome) {
            if ($outcome === PortalFeedOutcome::Completed) {
                continue;
            }

            $short[] = $outcome === PortalFeedOutcome::Partial ? $view : $view.' ('.$outcome->value.')';
        }

        return $short;
    }

    /**
     * One row per target the run touched, in the order the passes wrote them.
     *
     * @return list<array<int, string>>
     */
    public function rows(): array
    {
        $rows = [];
        foreach ($this->ledger->tables() as $table => $counts) {
            $rows[] = [$table, (string) $counts['created'], (string) $counts['updated'], (string) $counts['skipped']];
        }

        return $rows;
    }

    public function summary(): string
    {
        $totals = $this->ledger->totals();

        return $this->scope()." — {$totals['created']} created, {$totals['updated']} corrected,"
            ." {$totals['skipped']} already current, {$totals['refused']} refused.";
    }

    /**
     * How far the load was asked to go, since a run stopped after the calendar and a run that found nothing
     * left to do both report small numbers.
     */
    private function scope(): string
    {
        $scope = $this->through === null ? 'every view' : 'every view through '.$this->through;

        return $this->limit === null ? $scope : $scope.' (capped at '.$this->limit.' per view)';
    }

    /**
     * The rows the feed left alone, named until the list would bury the kinds of problem inside it.
     *
     * @return array{lines: list<string>, more: int}
     */
    public function refusals(): array
    {
        $all = $this->ledger->exceptions();

        return [
            'lines' => array_slice($all, 0, self::NAMED),
            'more' => max(0, count($all) - self::NAMED),
        ];
    }
}
