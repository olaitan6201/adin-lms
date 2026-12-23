<?php

namespace App\Services\Portal;

use Generator;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * How a hydration writer consumes one published view.
 *
 * Two things every writer would otherwise repeat: the batch walk, and turning a portal reference into the
 * record it names. Both report through the run rather than returning a failure value, because a writer that
 * has to handle each unresolvable reference itself ends up with the same twelve branches everywhere.
 */
final class PortalViewFeed
{
    /** Retry a batch on a deadlock, the same figure the roster feed uses for its write-heavy transactions. */
    private const int ATTEMPTS = 3;

    public function __construct(
        private readonly PortalReader $reader,
        private readonly ?int $limit = null,
    ) {}

    /**
     * One published view walked in source order under one snapshot, a batch at a time, each batch in its own
     * local transaction. The portal connection is never inside that transaction — cross-connection atomicity
     * does not exist, which is why the run reports a digest rather than promising an all-or-nothing load.
     *
     * The portal's own read transaction spans the whole walk, which is what one consistent snapshot costs: a
     * writer that works on each row as it arrives holds the source open while it does. Keeping the source server's
     * snapshot short is why a writer that reaches outside the feed reads its rows after the walk rather than during
     * it — the photograph register notes the objects its walk reaches and asks the media host for their bytes once
     * the snapshot is released.
     *
     * Each batch consults {@see PortalReceiptStanding} before it calls a writer, so a record the institution has
     * retired, a row the receipt already outranks and a record this snapshot names twice are reported rather than
     * written. Each accepted row is also written to the run's receipts inside the same transaction as the records
     * it placed, so a receipt cannot name a row the LMS does not hold — and a batch that rolls back takes its
     * receipts with it, which is why the run counts only what its committed batches reached. A batch notes the run's
     * standing before it opens and returns to it at the head of every attempt, so the retry Laravel runs after a
     * deadlock writes its rows and reads its receipts as if for the first time.
     *
     * A writer that reaches outside the feed passes $settle, which runs once the source snapshot has closed and
     * before the run is sealed. Its row belongs to this walk — it was the walk that noted it — so what it refuses
     * is counted as a declined row and what it places lands on the receipt line the walk opened, rather than
     * arriving after the seal has written its numbers and nothing is left to carry them.
     *
     * @param  callable(PortalHydrationRun, PortalRow): void  $write
     * @param  (callable(PortalHydrationRun, PortalFeedJournal): void)|null  $settle
     */
    public function walk(PortalHydrationRun $run, string $view, callable $write, ?callable $settle = null): void
    {
        $journal = $run->journal();
        [$seen, $declined] = [0, 0];

        try {
            [$opened, $closed] = $this->reader->snapshot($view, function (PortalSnapshot $seal, Generator $pages) use ($run, $write, $journal, &$seen, &$declined): void {
                $journal->open($seal, $this->limit);

                foreach ($pages as $batch) {
                    [$fresh, $refused] = $this->batch($batch, $run, $write, $journal, $seen);
                    $seen += $fresh;
                    $declined += $refused;

                    if ($this->past($seen)) {
                        return;
                    }
                }
            });

            $declined += $settle === null ? 0 : $this->settle($run, $settle);
        } catch (Throwable $thrown) {
            $journal->fail($seen, $declined, $thrown->getMessage());

            throw $thrown;
        }

        // A capped load is short by the operator's own choice, which the receipt already names; only a walk that
        // meant to finish has a gap worth reporting, including records the publisher stopped exporting.
        $capped = $this->past($seen);
        $gaps = $capped ? [] : $opened->gaps($closed, $seen);
        if (! $capped && $gaps === []) {
            $gaps = $journal->vanished($view, $opened->published);
        }

        foreach ($gaps as $reason) {
            $run->refuse($reason);
        }

        $sealed = $journal->seal($seen, $declined, $gaps, $capped);

        // Carried onto the run's counters as well as the receipts, because a preview seals nothing in the
        // ledger it writes and its operator still has to be told the read came up short.
        $run->ledger()->outcome($view, $sealed);
    }

    /**
     * One pass a writer takes once the source snapshot has closed, counted into the walk that noted its rows.
     *
     * The lines its records belong to were written by the batches above and have left the buffer, so the writer
     * opens each one again from its row before it places: an object fetched after the seal would otherwise land
     * beside a receipt that says nothing was placed for it.
     *
     * @param  callable(PortalHydrationRun, PortalFeedJournal): void  $settle
     */
    private function settle(PortalHydrationRun $run, callable $settle): int
    {
        $journal = $run->journal();
        $reported = $run->ledger()->refusals();

        $settle($run, $journal);
        $journal->flush();

        return $run->ledger()->refusals() - $reported;
    }

    /**
     * One batch written in its own transaction, returning the rows it reached and the rows it declined. Both are
     * counted afterwards rather than during, because a deadlock runs this very closure a second time: the batch
     * returns to the standing the run noted before it opened, so the retry resolves its records, counts its rows
     * and buffers its receipts from the batch that committed rather than from the one the rollback deleted.
     *
     * A row is declined whenever the run names it, whether the walk declined it before a writer saw it or the
     * writer found the record its reference names missing and stopped. Only the second kind is invisible to a
     * count of the walk's own declines, and a receipt that reports a load refusing nothing the desk has to fix
     * is the difference between a quiet register and a short one.
     *
     * @param  list<PortalRow>  $batch
     * @return array{0: int, 1: int}
     */
    private function batch(array $batch, PortalHydrationRun $run, callable $write, PortalFeedJournal $journal, int $seen): array
    {
        [$reached, $declined] = [0, 0];
        $standing = $run->standing();

        DB::transaction(function () use ($batch, $run, $write, $journal, $seen, $standing, &$reached, &$declined): void {
            $run->return_to($standing);
            [$reached, $declined] = [0, 0];
            $receipts = PortalReceiptStanding::forBatch($batch);

            foreach ($batch as $row) {
                if ($this->past($seen + $reached)) {
                    break;
                }

                $reached++;
                $reported = $run->ledger()->refusals();

                $reason = $receipts->refusal($row);
                if ($reason === null) {
                    $journal->reading($row);
                    $receipts->took($row);
                    $write($run, $row);
                    if ($run->ledger()->refusals() > $reported && $journal->drop()) {
                        $receipts->retract($row);
                    }
                } else {
                    $run->refuse($reason);
                }

                if ($run->ledger()->refusals() > $reported) {
                    $declined++;
                }
            }

            $journal->flush($receipts->read());
        }, self::ATTEMPTS);

        return [$reached, $declined];
    }

    /**
     * The record a portal reference names. A reference to something the feed has not published is the
     * portal's problem to fix, so the row is reported rather than left to fail a foreign key.
     *
     * @param  array<string, mixed>  $lookup
     */
    public function refer(PortalHydrationRun $run, PortalRow $row, string $table, array $lookup): ?string
    {
        $id = $run->id($table, $lookup);
        if ($id === null) {
            $label = PortalHydrationValues::key($lookup);
            $run->refuse($row->label().': names '.$table.' '.$label.', which the feed has not placed.');
        }

        return $id;
    }

    /**
     * Whether the operator asked for less of this view than the portal publishes. A capped load is a partial
     * one, which is why the receipt names the cap rather than letting a short count read as a quiet register.
     */
    private function past(int $seen): bool
    {
        return $this->limit !== null && $seen >= $this->limit;
    }
}
