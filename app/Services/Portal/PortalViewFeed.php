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

    /**
     * The values each view uses for a record's own condition rather than for its retirement.
     *
     * A register above the programme says a faculty is `active` or it is not, so anything else is news of a
     * record that has left the institution. The delivery chain does not work that way: an offering is
     * `scheduled` then `running`, a learner holds a status of their own, and a registration is `withdrawn`
     * while the record of it stays. Those are states a writer maps into a live row, and a status outside the
     * list is treated as retirement rather than written into a column the target reads as an enum.
     */
    private const CONDITIONS = [
        'enrolments' => ['registered', 'withdrawn'],
        'offerings' => ['scheduled', 'running'],
        'students' => ['active', 'provisional', 'on_leave', 'deferred', 'suspended', 'withdrawn', 'graduated'],
    ];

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
     * writer that works on each row as it arrives — the photograph register fetches bytes from the media host —
     * holds the source open while it does. Keeping the source server's snapshot short is the reason a writer
     * that reaches outside the feed reads its rows after the walk rather than during it.
     *
     * A row the portal has retired is reported instead of written: the registers here are live records, and a
     * withdrawn faculty has no retired state to sit in. A view that uses status for the record's own condition
     * hands every row it publishes to its writer instead. Each accepted row is also written to the run's
     * receipts inside the same transaction as the records it placed, so a receipt cannot name a row the LMS
     * does not hold — and a batch that rolls back takes its receipts with it, which is why the run counts only
     * what its committed batches reached.
     *
     * @param  callable(PortalHydrationRun, PortalRow): void  $write
     */
    public function walk(PortalHydrationRun $run, string $view, callable $write): void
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
        } catch (Throwable $thrown) {
            $journal->fail($seen, $declined, $thrown->getMessage());

            throw $thrown;
        }

        // A capped load is short by the operator's own choice, which the receipt already names; only a walk
        // that meant to finish has a gap worth reporting.
        $gaps = $this->past($seen) ? [] : $opened->gaps($closed, $seen);
        foreach ($gaps as $reason) {
            $run->refuse($reason);
        }

        $journal->seal($seen, $declined, $gaps, $this->past($seen));
    }

    /**
     * One batch written in its own transaction, returning the rows it reached and the rows it declined. Both
     * are counted afterwards rather than during, because a batch retried on a deadlock runs its rows a second
     * time and the walk's position is the one the LMS actually holds.
     *
     * @param  list<PortalRow>  $batch
     * @return array{0: int, 1: int}
     */
    private function batch(array $batch, PortalHydrationRun $run, callable $write, PortalFeedJournal $journal, int $seen): array
    {
        [$fresh, $refused] = [0, 0];

        DB::transaction(function () use ($batch, $run, $write, $journal, $seen, &$fresh, &$refused): void {
            foreach ($batch as $row) {
                if ($this->past($seen + $fresh)) {
                    break;
                }

                $fresh++;
                $status = $this->retired($row);
                if ($status === null) {
                    $journal->reading($row);
                    $write($run, $row);

                    continue;
                }

                $refused++;
                $run->refuse($this->retirement($row, $status));
            }

            $journal->flush();
        }, self::ATTEMPTS);

        return [$fresh, $refused];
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
     * The status that tells the feed this record has left the institution's registers rather than changed
     * shape inside one.
     */
    private function retired(PortalRow $row): ?string
    {
        if (! PortalViewContract::publishes($row->view, 'status')) {
            return null;
        }

        $status = $row->optional('status');
        if ($status === null || $status === 'active') {
            return null;
        }

        return in_array($status, self::CONDITIONS[$row->view] ?? [], true) ? null : $status;
    }

    private function retirement(PortalRow $row, string $status): string
    {
        return $row->label().': the portal marks it '.$status.', which these registers cannot hold.';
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
