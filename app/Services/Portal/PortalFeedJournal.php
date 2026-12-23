<?php

namespace App\Services\Portal;

use App\Enums\PortalFeedOutcome;
use App\Models\PortalFeedRecord;
use App\Models\PortalFeedRun;
use Illuminate\Support\Facades\DB;

/**
 * The receipts a hydration run leaves about itself, written beside the rows it placed.
 *
 * A run's truth is not held in the registers it wrote: a course row does not say which portal revision it came
 * from, and the audit trail speaks only when a value moved, so a replay that changed nothing is invisible there.
 * This records the operational half — one run per view walked, carrying the seal it read under and the rows its
 * committed batches reached, plus one line per accepted source row holding the revision and payload the LMS took.
 * The lines themselves are buffered and written by {@see PortalReceiptLines}; the run row sits outside that, opened
 * before the first batch and sealed after the last, which is how a load interrupted mid-way leaves something to
 * read. A preview writes neither, because a preview promises nothing.
 */
final class PortalFeedJournal
{
    private ?string $runId = null;

    private PortalReceiptLines $lines;

    public function __construct(
        private readonly bool $writes,
        private readonly ?string $actorId = null,
    ) {
        $this->lines = new PortalReceiptLines;
    }

    /** Begin one view's run from the seal it reads under, so an interrupted load still names its starting point. */
    public function open(PortalSnapshot $seal, ?int $cap): void
    {
        if (! $this->writes) {
            return;
        }

        $this->runId = (string) PortalFeedRun::forceCreate([
            'source' => PortalHydrationLedger::SUBJECT,
            'view' => $seal->view,
            'cap' => $cap,
            'publisher_revision' => $seal->revision,
            'rows_published' => $seal->published,
            'rows_orderable' => $seal->orderable,
            'outcome' => PortalFeedOutcome::Running,
            'started_at' => now(),
            'actor_id' => $this->actorId,
        ])->id;

        $this->lines->begin($this->runId);
    }

    public function reading(PortalRow $row): void
    {
        $this->lines->reading($row);
    }

    public function target(string $view, string $table, string $id): void
    {
        $this->lines->target($view, $table, $id);
    }

    /**
     * The record a collaborator wrote for the row being read, which the feed could not place itself.
     *
     * The roster importer owns an enrolment and answers only whether it changed, so no identifier arrives through
     * {@see self::target()} the way one does for a record the feed wrote. The pair the entry was applied to is the
     * row's natural key, so the record is read back from it and named on the line the walk opened. Without that
     * name nothing can later tell that a registration the registers hold has stopped being exported, which is the
     * one thing a receipt is for.
     *
     * @param  array<string, mixed>  $key  the target's natural key columns
     */
    public function attest(string $view, string $table, array $key): void
    {
        $id = DB::table($table)->where($key)->value('id');
        if ($id !== null) {
            $this->lines->target($view, $table, (string) $id);
        }
    }

    /** Forget the line for a row the writer refused, answering whether anything was forgotten. */
    public function drop(): bool
    {
        return $this->lines->drop();
    }

    /**
     * Carry the buffered lines into the transaction about to commit their register rows, noting the receipts whose
     * rows this batch judged as read under this run.
     *
     * @param  array<string, list<string>>  $read
     */
    public function flush(array $read = []): void
    {
        $this->lines->flush($read);
    }

    /** Forget the lines a batch buffered but never wrote, which is all a rolled-back attempt leaves behind. */
    public function discard(): void
    {
        $this->lines->discard();
    }

    /**
     * The records this view placed for an earlier load and no longer names. A row the publisher stopped exporting
     * is news about the export, not permission to delete: the register keeps the record and everything hanging
     * beneath it, and the operator hears that the feed went quiet. The count is a lower bound rather than a list,
     * because a view that lost one record and gained another has no difference left to show — it never reads high,
     * which is what makes it worth sealing a run on.
     *
     * @return list<string>
     */
    public function vanished(string $view, int $published): array
    {
        if ($this->runId === null) {
            return [];
        }

        $held = PortalFeedRecord::query()->where('view', $view)->whereNotNull('target_table')->count();
        if ($held <= $published) {
            return [];
        }

        $quiet = $held - $published;
        $plural = $quiet === 1 ? 'record' : 'records';

        return ["{$view}: the registers hold {$held} records the feed has placed and this snapshot publishes {$published}, so {$quiet} {$plural} stopped being exported; nothing was removed."];
    }

    /**
     * Close the run on what the walk found. A capped load is partial on its own terms, and a seal that reports a
     * gap is partial whatever the counts say, because the registers are short of records the portal holds. The
     * outcome is returned as well as written so the walk can carry it onto the run's counters, which even a
     * preview has: a preview files no receipts here but still has to be read as short.
     */
    public function seal(int $read, int $refused, array $gaps, bool $capped): PortalFeedOutcome
    {
        $outcome = $gaps !== [] || $capped ? PortalFeedOutcome::Partial : PortalFeedOutcome::Completed;
        $this->close($read, $refused, $gaps, $outcome);

        return $outcome;
    }

    /**
     * Close the run for a walk that did not finish, naming the error that stopped it. The batches already
     * committed stay committed, which is what makes the run row worth reading afterwards.
     */
    public function fail(int $read, int $refused, string $reason): void
    {
        $this->close($read, $refused, [$reason], PortalFeedOutcome::Failed);
    }

    private function close(int $read, int $refused, array $gaps, PortalFeedOutcome $outcome): void
    {
        if ($this->runId === null) {
            return;
        }

        $runId = $this->runId;
        $this->runId = null;
        $this->lines->begin(null);

        DB::transaction(function () use ($gaps, $outcome, $read, $refused, $runId): void {
            PortalFeedRun::query()->whereKey($runId)->update([
                'rows_read' => $read,
                'rows_refused' => $refused,
                'gaps' => json_encode($gaps, JSON_THROW_ON_ERROR),
                'outcome' => $outcome->value,
                'sealed_at' => now(),
                'updated_at' => now(),
            ]);

            if ($outcome === PortalFeedOutcome::Completed) {
                PortalFeedRecord::query()->where('run_id', $runId)->update(['complete_run_id' => $runId, 'updated_at' => now()]);
            }
        });
    }
}
