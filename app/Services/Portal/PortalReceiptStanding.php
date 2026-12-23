<?php

namespace App\Services\Portal;

use App\Models\PortalFeedRecord;

/**
 * What a batch may write, answered from one read rather than one read per row.
 *
 * A batch is two hundred rows and a replay asks the same question of every one of them: has a load already taken
 * this record at a newer revision, or at the same revision with different bytes? {@see PortalRowStanding} settles
 * that question and has always had to fetch the answer itself, so the hottest path in the feed asked the receipts
 * table twice hundred times to walk twice hundred rows. The receipts are unique on (view, key_digest), so one read
 * per view answers the whole batch from that index.
 *
 * The table cannot answer the second half of the question. Receipt lines leave {@see PortalReceiptLines} only when
 * their batch commits, so a view that names one record twice inside a single batch shows neither row to a table
 * read: the walk wrote the record twice and filed one line, and nothing said which row the institution meant. Each
 * row this batch takes is therefore noted here too, and a repeat is measured against that note as it would be
 * against a stored line. A repeat carrying a newer revision still advances the register, because that is what the
 * same rule does across loads.
 *
 * The note lives beside one transaction rather than on the run. A batch that loses a deadlock is run again against
 * a register its rollback restored, so the retry reads the receipts afresh and forgets what the failed attempt
 * thought it had taken.
 *
 * The batch's rows are also named here as they are judged, which is the set {@see PortalFeedJournal} marks with the
 * open run. Nothing else can produce that list: the walk skips rows a cap has passed without asking about them, and
 * the rows it did ask about include the ones it declined — and a record the feed declined is still a record the
 * portal exported, so it must not read as one that went quiet.
 *
 * @see PortalViewFeed::batch()
 */
final class PortalReceiptStanding
{
    /**
     * The receipts filed for rows this batch could collide with, by key digest.
     *
     * @var array<string, PortalFeedRecord>
     */
    private array $filed = [];

    /**
     * The revision this batch took for a key, by key digest.
     *
     * @var array<string, int>
     */
    private array $taken = [];

    /**
     * The keys this batch was asked to judge, by view and key digest.
     *
     * @var array<string, array<string, true>>
     */
    private array $judged = [];

    /**
     * The receipts this batch's rows name, read once per view the batch carries.
     *
     * A walk reads one view at a time, so a batch that spans two views is a caller that left the feed; the read
     * covers it anyway rather than answering from the first view's rows alone.
     *
     * @param  list<PortalRow>  $batch
     */
    public static function forBatch(array $batch): self
    {
        $standing = new self;
        $digests = [];
        foreach ($batch as $row) {
            $digests[$row->view][] = $row->keyDigest();
        }

        foreach ($digests as $view => $keys) {
            $records = PortalFeedRecord::query()->where('view', $view)->whereIn('key_digest', $keys)->get();
            foreach ($records as $record) {
                $standing->filed[(string) $record->key_digest] = $record;
            }
        }

        return $standing;
    }

    /**
     * Why this row does not reach a writer, or null when the batch may place it.
     *
     * Asking is recorded as reading the row, which is what the run's receipt marks afterwards: a row this standing
     * declined was still a record the portal exported in this snapshot.
     */
    public function refusal(PortalRow $row): ?string
    {
        $digest = $row->keyDigest();
        $this->judged[$row->view][$digest] = true;

        return PortalRowStanding::refusal($row, $this->filed[$digest] ?? null) ?? $this->repeated($row, $digest);
    }

    /**
     * The digests this batch judged, by view, which are the receipts the open run read.
     *
     * Keyed by view so the write that carries them there arrives on the index the receipts keep themselves by.
     *
     * @return array<string, list<string>>
     */
    public function read(): array
    {
        return array_map('array_keys', $this->judged);
    }

    /**
     * Note the row this batch took, so a second row naming the same record is measured against it.
     *
     * A newer repeat calls this again and moves the note forward, which is how a third row for the same key is
     * measured against the revision the batch last took rather than the first one it saw.
     */
    public function took(PortalRow $row): void
    {
        $this->taken[$row->keyDigest()] = $row->revision();
    }

    /**
     * Forget a note whose receipt line the journal dropped — a row the walk ended up not taking.
     *
     * A writer that refused the row and placed nothing leaves no line behind, so a later row naming the same record
     * deserves its own turn at the register rather than being declined against a write that never happened. A
     * preview files no lines and so keeps the note, which costs it one reported refusal on a run that writes nothing.
     */
    public function retract(PortalRow $row): void
    {
        unset($this->taken[$row->keyDigest()]);
    }

    /**
     * The batch's own row for this key, which is the half the stored receipts cannot show.
     */
    private function repeated(PortalRow $row, string $digest): ?string
    {
        $taken = $this->taken[$digest] ?? null;
        if ($taken === null || $taken < $row->revision()) {
            return null;
        }

        return $row->label().': this snapshot names it at revision '.$taken.' and again at '.$row->revision().', so the walk keeps the row it took and reports the repeat.';
    }
}
