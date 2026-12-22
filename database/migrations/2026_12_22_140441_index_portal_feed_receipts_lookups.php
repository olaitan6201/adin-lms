<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The two receipt lookups the tables were built for and were left to answer from their primary key.
 *
 * The integrations desk reads the newest walk of every view on each page load, and the receipts index it has
 * leads with the view but carries the outcome and the sealed moment — enough to ask how a view finished, not
 * enough to find the run that finished it last, so the grouping read every row of the run table to reach the
 * started_at it was ordering on. The pair below answers that walk from the index alone.
 *
 * The records index is the seal. Closing a completed walk marks every line that run filed as carried to the end,
 * which is an update by `run_id` across the largest table the feed writes; a foreign key is enough for MySQL to
 * index the column by itself and for PostgreSQL to leave it entirely unindexed, where the update is a sequential
 * scan of every row the feed has ever accepted inside the transaction that seals the run. The named index is
 * therefore added only where the engine has not already made one, so the write does not carry two.
 *
 * Nothing indexes `complete_run_id`, which the feed writes at the same moment and no reader filters on, nor the
 * vanished-record count, whose equality on the view is already served by the leading column of the unique
 * (view, key_digest) the receipts key themselves on.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->add('portal_feed_runs', ['view', 'started_at'], 'portal_feed_runs_view_started_idx');
        $this->add('portal_feed_records', ['run_id'], 'portal_feed_records_run_idx', ['portal_feed_records_run_id_foreign']);
    }

    public function down(): void
    {
        $this->drop('portal_feed_runs', 'portal_feed_runs_view_started_idx');
        $this->drop('portal_feed_records', 'portal_feed_records_run_idx');
    }

    /**
     * The index over these columns, unless the table already answers this lookup — including under the name a
     * foreign key earned for itself, which is what MySQL made of `run_id` and PostgreSQL was not.
     *
     * @param  list<string>  $columns
     * @param  list<string>  $held
     */
    private function add(string $on, array $columns, string $name, array $held = []): void
    {
        if ($this->held($on, array_merge([$name], $held))) {
            return;
        }

        Schema::table($on, function (Blueprint $table) use ($columns, $name): void {
            $table->index($columns, $name);
        });
    }

    /**
     * Whether the table already answers this lookup under any of these names, however it came to hold them.
     *
     * @param  list<string>  $names
     */
    private function held(string $on, array $names): bool
    {
        foreach ($names as $name) {
            if (Schema::hasIndex($on, $name)) {
                return true;
            }
        }

        return false;
    }

    private function drop(string $on, string $name): void
    {
        if (! Schema::hasIndex($on, $name)) {
            return;
        }

        Schema::table($on, function (Blueprint $table) use ($name): void {
            $table->dropIndex($name);
        });
    }
};
