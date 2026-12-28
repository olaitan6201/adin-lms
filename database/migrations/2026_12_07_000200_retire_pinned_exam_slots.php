<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A sitting draws its paper from the question banks it was scheduled against, so a slot names a bank.
 *
 * `exam_slots.fixed_version_id` carried the "select fixed question revisions" gesture: the author pinned
 * one revision into the blueprint instead of letting the paper draw it. That input is gone, and the drawn
 * revision was never the reproducibility record anyway — `attempt_questions.version_id` is, written when
 * the attempt opens. Each pinned slot already names the bank its question belongs to, so the blueprint
 * is retargeted at that bank before the column is retired. No attempt, response or score is touched.
 *
 * SQLite cannot drop a column an inline foreign key references, so the table is rebuilt there; MySQL and
 * PostgreSQL take the constraint off first and drop the column in place.
 */
return new class extends Migration
{
    private const CHECK = 'exam_slots_valid';

    private const POSITION = 'exam_slots_exam_position_uq';

    private const PINNED = 'exam_slots_fixed_version_id_foreign';

    public function up(): void
    {
        if (! Schema::hasColumn('exam_slots', 'fixed_version_id')) {
            return;
        }

        $this->release();
        $this->assignBanks();
        $this->retire();
        $this->requireBank();
    }

    public function down(): void
    {
        throw new LogicException('A scheduled paper is bank-drawn only; the pinned slot column is retired forward-only.');
    }

    /**
     * Drop the either/or rule that refuses a slot naming both a pinned revision and a bank.
     */
    private function release(): void
    {
        if ($this->isSqlite()) {
            foreach (['INSERT', 'UPDATE'] as $event) {
                DB::statement('DROP TRIGGER IF EXISTS '.self::CHECK."_{$event}");
            }

            return;
        }

        if ($this->usesDropCheck()) {
            DB::statement('ALTER TABLE exam_slots DROP CHECK '.self::CHECK);

            return;
        }

        DB::statement('ALTER TABLE exam_slots DROP CONSTRAINT '.self::CHECK);
    }

    /**
     * Point every pinned slot at the bank that owns its question, which is what the paper draws from.
     */
    private function assignBanks(): void
    {
        $rows = DB::table('exam_slots')
            ->join('question_versions as version', 'version.id', '=', 'exam_slots.fixed_version_id')
            ->join('questions as question', 'question.id', '=', 'version.question_id')
            ->whereNull('exam_slots.draw_from_bank_id')
            ->get(['exam_slots.id as slot', 'question.bank_id as bank']);
        foreach ($rows as $row) {
            DB::table('exam_slots')->where('id', $row->slot)->update(['draw_from_bank_id' => $row->bank]);
        }
    }

    private function retire(): void
    {
        if ($this->isSqlite()) {
            $this->rebuild();

            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE exam_slots DROP FOREIGN KEY '.self::PINNED);
        }

        DB::statement('ALTER TABLE exam_slots DROP COLUMN fixed_version_id');
    }

    /**
     * Recreate the table without the pinned column: a slot is a bank draw with its own marks. SQLite index
     * names are database-wide, so the live table's index is dropped before the replacement is built.
     */
    private function rebuild(): void
    {
        Schema::table('exam_slots', function (Blueprint $table): void {
            $table->dropUnique(self::POSITION);
        });
        Schema::create('exam_slots_retired', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('exam_id')->constrained('examinations');
            $table->integer('position');
            $table->foreignUuid('draw_from_bank_id')->constrained('question_banks');
            $table->decimal('points', 24, 8);
            $table->unique(['exam_id', 'position'], self::POSITION);
            $table->timestamps();
        });
        DB::statement('INSERT INTO exam_slots_retired
            (id, exam_id, position, draw_from_bank_id, points, created_at, updated_at)
            SELECT id, exam_id, position, draw_from_bank_id, points, created_at, updated_at FROM exam_slots');
        Schema::drop('exam_slots');
        Schema::rename('exam_slots_retired', 'exam_slots');
    }

    /**
     * A slot must name a bank now that it cannot pin a revision. The rebuilt SQLite table already declares
     * the column not null, so only the server engines take the rule as a constraint.
     */
    private function requireBank(): void
    {
        if ($this->isSqlite()) {
            return;
        }

        DB::statement('ALTER TABLE exam_slots ADD CONSTRAINT '.self::CHECK.' CHECK (draw_from_bank_id IS NOT NULL)');
    }

    /**
     * MySQL removes a named CHECK with DROP CHECK; MariaDB and PostgreSQL use DROP CONSTRAINT.
     */
    private function usesDropCheck(): bool
    {
        return DB::getDriverName() === 'mysql' && ! DB::connection()->isMaria();
    }

    private function isSqlite(): bool
    {
        return DB::getDriverName() === 'sqlite';
    }
};
