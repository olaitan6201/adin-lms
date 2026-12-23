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
     * Carry the buffered lines into the transaction about to commit their register rows, and note on the receipts
     * whose rows this batch judged that the open run read them.
     *
     * The note is separate from the lines on purpose. A row the standing declined opens no line and is still a
     * record the portal exported in this snapshot, so it has to be noted or the seal reads it as one the feed
     * stopped sending. Lines reopened after the snapshot has closed belong to rows their batch already noted.
     *
     * @param  array<string, list<string>>  $read  key digests this batch judged, by view
     */
    public function flush(array $read = []): void
    {
        if ($this->runId === null) {
            return;
        }

        $lines = $this->lines;
        $this->lines = [];

        $placed = array_filter($lines, fn (array $line): bool => $line['target_id'] !== null);
        $reported = array_filter($lines, fn (array $line): bool => $line['target_id'] === null);

        $this->write($placed, ['key_data', 'source_revision', 'payload_digest', 'target_table', 'target_id', 'run_id', 'updated_at']);
        $this->write($reported, ['key_data', 'run_id', 'updated_at']);
        $this->note($read);
    }

    /**
     * Forget the line for a row the walk's own writer refused, which is the last one it opened. The refusal is
     * already named in the run's exceptions, and a line beside it would claim a payload the registers do not hold —
     * which is what tells a later load its bytes were taken and leaves it asking for nothing. A line the writer
     * placed is kept: a refusal raised beside a record that landed is news about something else. Whether one was
     * forgotten is answered back, so the batch can drop the row from the standing it took it under.
     */
    public function drop(): bool
    {
        $last = array_key_last($this->lines);
        if ($last === null || $this->lines[$last]['target_id'] !== null) {
            return false;
        }

        unset($this->lines[$last]);

        return true;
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

    /**
     * Mark the receipts this batch's rows name as read under the open run, whether the run took them or declined
     * them. A digest no receipt answers to belongs to a record the feed has never held, so there is nothing to mark.
     *
     * @param  array<string, list<string>>  $read
     */
    private function note(array $read): void
    {
        foreach ($read as $view => $digests) {
            PortalFeedRecord::query()->where('view', $view)->whereIn('key_digest', $digests)
                ->update(['last_read_run_id' => $this->runId, 'updated_at' => now()]);
        }
    }
}
