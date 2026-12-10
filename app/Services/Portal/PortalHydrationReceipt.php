<?php

namespace App\Services\Portal;

/**
 * What one hydration run did, in the shape an operator reads at a terminal.
 *
 * The ledger counts per target table rather than globally, because a receipt that says "41 records" hides whether
 * those were 41 new offerings or 41 renamed faculties. This adds the two facts only the command knows — that the
 * run wrote nothing, and how far into the pipeline it was asked to go — so a short count can be told apart from a
 * register that was genuinely already current.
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
        return $this->preview
            ? 'Portal feed previewed: no row was written.'
            : 'Portal feed loaded into the academic registers.';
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
