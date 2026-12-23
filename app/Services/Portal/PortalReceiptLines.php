<?php

namespace App\Services\Portal;

use App\Models\PortalFeedRecord;
use Illuminate\Support\Str;

/**
 * The receipt lines an open run has buffered, and the batch of them about to commit.
 *
 * A line begins when the walk accepts a source row and is written inside its batch's own transaction, so a line and
 * the register row beside it commit together or not at all. That pairing is why the buffer belongs to a batch rather
 * than to the run: a rolled-back attempt leaves lines behind for rows its retry never reached, so the retry clears the
 * buffer before it counts them again. Only a writer that placed a record moves the revision and the payload a line
 * carries: a line that placed nothing refreshes the run that reached it and keeps what an earlier accepted write
 * recorded, and a row its own writer refused leaves no line at all. A load that took a row would otherwise be read,
 * on the next pass, as one that had already taken it. Nothing is buffered while no run is open, which is what a
 * preview keeps it from promising.
 */
final class PortalReceiptLines
{
    /**
     * @var list<array<string, mixed>>
     */
    private array $lines = [];

    private ?string $runId = null;

    /** Take over the buffering for a run that has been opened, or stop buffering when its run is sealed. */
    public function begin(?string $runId): void
    {
        $this->runId = $runId;
        $this->lines = [];
    }

    /**
     * Begin the line for a row the walk accepted, before its writer has placed anything. A row the feed refuses is
     * not one the LMS holds, so it is named in the run's refusals rather than here.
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
     * Carry the buffered lines into the transaction about to commit their register rows.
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
        $this->write($reported, ['key_data', 'run_id', 'updated_at']);
    }

    /**
     * Forget the line for a row the walk's own writer refused, which is the last one it opened. The refusal is
     * already named in the run's exceptions, and a line beside it would claim a payload the registers do not hold —
     * which is what tells a later load its bytes were taken and leaves it asking for nothing. A line the writer
     * placed is kept: a refusal raised beside a record that landed is news about something else.
     */
    public function drop(): void
    {
        $last = array_key_last($this->lines);
        if ($last !== null && $this->lines[$last]['target_id'] === null) {
            unset($this->lines[$last]);
        }
    }

    /** Forget the lines a batch buffered but never wrote, which is all a rolled-back attempt leaves behind. */
    public function discard(): void
    {
        $this->lines = [];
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
