<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The examination hall counts breaches on the server, not in the candidate's browser.
 *
 * A lockdown signal used to be an audit row only: nothing held a running total, so a threshold could not be
 * enforced without re-reading the ledger, and nothing recorded that the candidate was told the rules before
 * their clock started. `violation_count` is the tally `ExamIntegrity` increments inside the same locked
 * transaction that writes the breach, so a replayed observation cannot inflate it and a distinct one cannot
 * be swallowed. `flagged_at` marks the attempt an invigilator has to look at because the hall ended it, and
 * `acknowledged_at` pins the moment the candidate accepted the rules that attempt was started under.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('examination_attempts', function (Blueprint $table): void {
            $table->unsignedSmallInteger('violation_count')->default(0)->after('state');
            $table->timestampTz('acknowledged_at')->nullable()->after('violation_count');
            $table->timestampTz('flagged_at')->nullable()->after('acknowledged_at');
        });
    }

    public function down(): void
    {
        Schema::table('examination_attempts', function (Blueprint $table): void {
            $table->dropColumn(['violation_count', 'acknowledged_at', 'flagged_at']);
        });
    }
};
