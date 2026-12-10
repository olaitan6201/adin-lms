<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A cohort code names one intake, so two rows claiming it is a conflict rather than a variant.
 *
 * `entry_cohorts` was created in 2026_11_27_212121 with a `code` column and no index over it, which was
 * tolerable while only the gradebook desk wrote cohorts by hand. The portal feed keys its rows on the
 * published `cohorts.code`, and a replay has to land on the row it already created instead of adding a
 * second one the placement register would then split its history across. The index makes that a database
 * guarantee rather than a property of the writer.
 *
 * Duplicate codes are counted before the index is attempted: the migration would otherwise fail with a raw
 * engine error and leave an operator guessing which intake to reconcile.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasIndex('entry_cohorts', 'entry_cohorts_code_uq')) {
            return;
        }

        $claimed = DB::table('entry_cohorts')
            ->select('code')
            ->groupBy('code')
            ->havingRaw('count(*) > 1')
            ->orderBy('code')
            ->pluck('code')
            ->all();

        if ($claimed !== []) {
            throw new LogicException(
                'Entry cohort codes ('.implode(', ', $claimed).') name more than one intake. Merge the rows and repoint their placements before the unique index can be built.'
            );
        }

        Schema::table('entry_cohorts', function (Blueprint $table): void {
            $table->unique('code', 'entry_cohorts_code_uq');
        });
    }

    public function down(): void
    {
        throw new LogicException('Entry cohort code uniqueness is forward-only; the portal feed replays against it.');
    }
};
