<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lessons and live classes are authored by every lecturer allocated to an offering, so two people can
 * hold the same record open at once. A write must therefore say which revision it was read from, and
 * the row must say who last wrote it: `revision` is the token an editor sends back, `updated_by` names
 * the person a refused save points them to. Both follow the counter already used by teaching plans,
 * material versions and grade revisions. Rows this migration cannot see an edit for keep revision 1;
 * a row whose stored update instant is later than its creation instant has demonstrably been written
 * once after it was made, so it starts at 2.
 */
return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const RECORDS = ['modules', 'classes'];

    public function up(): void
    {
        foreach (self::RECORDS as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->unsignedInteger('revision')->default(1)->after('title');
                $blueprint->foreignUuid('updated_by')->nullable()->constrained('users');
            });
            DB::table($table)->whereNotNull('updated_at')->whereColumn('updated_at', '>', 'created_at')->update(['revision' => 2]);
        }
    }

    public function down(): void
    {
        foreach (self::RECORDS as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropConstrainedForeignId('updated_by');
                $blueprint->dropColumn('revision');
            });
        }
    }
};
