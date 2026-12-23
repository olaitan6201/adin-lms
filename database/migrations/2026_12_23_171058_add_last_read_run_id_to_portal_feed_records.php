<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A receipt that says which walk last read its row, not only which walk last took it.
 *
 * The feed answers one question from these lines that the registers cannot: did the portal stop exporting a record
 * it used to send? It answered that from a count — held lines against the rows the view published — which could
 * never over-report but went silent whenever a view lost one record and gained another in the same snapshot, the
 * shape a retiring institution actually produces. The exact answer needs each line to remember the walk that read
 * it, so a walk that came up short can name the records nobody read it into.
 *
 * `run_id` could not carry that meaning. It names the walk that most recently accepted the row, and a walk that
 * read a row and declined it — retired, or outranked by the receipt already filed — must not rewrite who wrote the
 * bytes beside it. The two markers differ for exactly the rows the old count got wrong, so they are two columns.
 *
 * Existing lines are stamped from their own `run_id`: the walk that took a row certainly read it, so the first load
 * after this migration compares against a real read rather than a null it has to guess about. A line left null
 * would be reported as vanished by that first walk, which is the wrong direction to be wrong in for a register
 * whose whole purpose is that nothing was removed. The reference is not cascaded, as with the other two.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_feed_records', function (Blueprint $table): void {
            $table->foreignUuid('last_read_run_id')->nullable()->constrained('portal_feed_runs');
        });

        DB::table('portal_feed_records')->whereNull('last_read_run_id')->update(['last_read_run_id' => DB::raw('run_id')]);
    }

    public function down(): void
    {
        Schema::table('portal_feed_records', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('last_read_run_id');
        });
    }
};
