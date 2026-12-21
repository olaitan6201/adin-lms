<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the portal feed actually did, kept by the feed rather than inferred from the registers it wrote.
 *
 * The registers cannot answer this on their own. A course row does not say which feed revision it came from,
 * and an audit entry only appears when a value moved, so a replay that changed nothing leaves no trace at all
 * — which is the correct state for the trail and the wrong state for an operator asking whether the load
 * finished. These two tables carry the operational half of that story: one run per view walked, and one line
 * per source row the feed accepted.
 *
 * The split is deliberate. `portal_feed_runs` is bounded by the views the contract publishes, so a handshake
 * can report the last complete, partial or failed load for one view without scanning the registers.
 * `portal_feed_records` is bounded by the rows, and it is the only place the feed's own ordering survives the
 * load: `source_revision` and `payload_digest` together are what let a replay tell a row that stands where it
 * was from one the publisher changed beneath a revision the LMS had already accepted.
 *
 * A run counts the rows its committed batches reached and the part of those the registers declined, not the
 * tables it wrote to: the counts come from the walk itself and stand up under a batch that rolled back, whereas
 * a create/update tally taken from the in-memory ledger would claim rows a rolled-back transaction never placed.
 * Which tables moved, and by how much, is already the audit trail's per-table entry for a run.
 *
 * `key_digest` rather than the key alone keeps the unique index inside the engine's index length, since a
 * composite of several portal codes can exceed it. The values themselves live in `key_data` so a person
 * reviewing a run can see which row a line names without opening the portal. The run references are not
 * cascaded: a receipt that vanishes because something else was deleted is not evidence of anything.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_feed_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('source', 64);
            $table->string('view', 64);
            $table->unsignedInteger('cap')->nullable();
            $table->unsignedBigInteger('publisher_revision')->nullable();
            $table->unsignedInteger('rows_published')->default(0);
            $table->unsignedInteger('rows_orderable')->default(0);
            $table->unsignedInteger('rows_read')->default(0);
            $table->unsignedInteger('rows_refused')->default(0);
            $table->json('gaps')->nullable();
            $table->string('outcome', 24);
            $table->timestampTz('started_at');
            $table->timestampTz('sealed_at')->nullable();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['view', 'outcome', 'sealed_at'], 'portal_feed_runs_view_outcome_sealed_idx');
        });

        Schema::create('portal_feed_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('view', 64);
            $table->char('key_digest', 64);
            $table->json('key_data');
            $table->unsignedBigInteger('source_revision');
            $table->char('payload_digest', 64);
            $table->string('target_table', 64)->nullable();
            $table->uuid('target_id')->nullable();
            $table->foreignUuid('run_id')->constrained('portal_feed_runs');
            $table->foreignUuid('complete_run_id')->nullable()->constrained('portal_feed_runs');
            $table->timestampsTz();
            $table->unique(['view', 'key_digest'], 'portal_feed_records_view_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_feed_records');
        Schema::dropIfExists('portal_feed_runs');
    }
};
