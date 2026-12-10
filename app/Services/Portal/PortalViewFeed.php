<?php

namespace App\Services\Portal;

use Illuminate\Support\Facades\DB;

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

    public function __construct(private readonly PortalReader $reader) {}

    /**
     * One published view walked in source order, a batch at a time, each batch in its own transaction. The
     * portal connection is never inside it — cross-connection atomicity does not exist, which is why the run
     * reports a digest rather than promising an all-or-nothing load.
     *
     * A row the portal has archived is reported instead of written: the registers here are live records, and
     * a withdrawn faculty has no retired state to sit in.
     *
     * @param  callable(PortalHydrationRun, PortalRow): void  $write
     */
    public function walk(PortalHydrationRun $run, string $view, callable $write): void
    {
        foreach ($this->reader->batches($view) as $batch) {
            DB::transaction(function () use ($batch, $run, $write): void {
                foreach ($batch as $row) {
                    $status = $this->archived($row);
                    if ($status === null) {
                        $write($run, $row);

                        continue;
                    }

                    $run->refuse($this->retirement($row, $status));
                }
            }, self::ATTEMPTS);
        }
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

    private function archived(PortalRow $row): ?string
    {
        if (! PortalViewContract::publishes($row->view, 'status')) {
            return null;
        }

        $status = $row->optional('status');

        return $status === null || $status === 'active' ? null : $status;
    }

    private function retirement(PortalRow $row, string $status): string
    {
        return $row->label().': the portal marks it '.$status.', which these registers cannot hold.';
    }
}
