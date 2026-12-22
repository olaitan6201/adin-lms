<?php

namespace App\Services\Portal;

use App\Enums\PortalFeedOutcome;
use App\Models\PortalFeedRecord;
use App\Models\PortalFeedRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The receipts a hydration run leaves about itself, written beside the rows it placed.
 *
 * A run's truth is not held in the registers it wrote: a course row does not say which portal revision it came
 * from, and the audit trail speaks only when a value moved, so a replay that changed nothing is invisible there.
 * This records the operational half — one run per view walked, carrying the seal it read under and the rows its
 * committed batches reached, plus one line per accepted source row holding the revision and payload the LMS took.
 * A receipt line is buffered and flushed inside its batch's own transaction, so a line and the register row it
 * names commit together or not at all; a batch that runs its rows a second time after a rollback discards the
 * buffer the failed attempt left, so a retry cannot write a line for a row it never reached. The run row sits
 * outside that, opened before the first batch and sealed after the last, which is how a load interrupted mid-way
 * leaves something to read. A preview writes neither, because a preview promises nothing.
 */
final class PortalFeedJournal
{
    private ?string $runId = null;

    /**
     * @var list<array<string, mixed>>
     */
    private array $lines = [];

    public function __construct(
        private readonly bool $writes,
        private readonly ?string $actorId = null,
    ) {}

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
    }

    /**
     * Begin the receipt line for a row the walk accepted, before its writer has placed anything. A row the feed
     * refuses is not one the LMS holds, so it is named in the run's refusals rather than here.
     */
    public function reading(PortalRow $row): void
    {
        if ($this->runId === null) {
            return;
        }

        $key = $row->key();
        $this->lines[] = [
            'view' => $row->view,
            'key_digest' => $row->keyDigest(),
            'key_data' => json_encode($key, JSON_THROW_ON_ERROR),
            'source_revision' => $row->revision(),
            'payload_digest' => $row->digest(),
            'target_table' => null,
            'target_id' => null,
        ];
    }

    /** The local row this source row became, keeping the first placement the writer makes: the record the view names. */
    public function target(string $view, string $table, string $id): void
    {
        $last = array_key_last($this->lines);
        if ($last === null || $this->lines[$last]['view'] !== $view || $this->lines[$last]['target_table'] !== null) {
            return;
        }

        $this->lines[$last]['target_table'] = $table;
        $this->lines[$last]['target_id'] = $id;
    }

    /**
     * Carry the buffered lines into the transaction about to commit their register rows. Lines whose writer
     * placed nothing keep whatever reference an earlier run recorded, so a row that falls into dispute does not
     * lose the record it was already pointing at.
     */
    public function flush(): void
    {
        if ($this->runId === null || $this->lines === []) {
            return;
        }

        $placed = array_filter($this->lines, fn (array $line): bool => $line['target_id'] !== null);
        $reported = array_filter($this->lines, fn (array $line): bool => $line['target_id'] === null);
        $this->lines = [];

        $this->write($placed, ['key_data', 'source_revision', 'payload_digest', 'target_table', 'target_id', 'run_id', 'updated_at']);
        $this->write($reported, ['key_data', 'source_revision', 'payload_digest', 'run_id', 'updated_at']);
    }

    /** Forget the lines a batch buffered but never wrote, which is all a rolled-back attempt leaves behind. */
    public function discard(): void
    {
        $this->lines = [];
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
        $this->lines = [];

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

    /**
     * @param  array<array-key, array<string, mixed>>  $lines
     * @param  list<string>  $changed
     */
    private function write(array $lines, array $changed): void
    {
        if ($lines === []) {
            return;
        }

        $now = now();
        $rows = [];
        foreach ($lines as $line) {
            $rows[] = $line + ['id' => (string) Str::uuid7(), 'created_at' => $now, 'updated_at' => $now, 'run_id' => $this->runId];
        }

        PortalFeedRecord::query()->upsert($rows, ['view', 'key_digest'], $changed);
    }
}
