<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A sitting's blueprint carries the questions the lecturer chose, so a slot names a question.
 *
 * `exam_slots.draw_from_bank_id` carried the "the desk draws from this bank" gesture: the lecturer named
 * banks and the drawing service filled each slot with a question of one. The lecturer now names the
 * question and the mark it carries, and a bank is only where that choice was made, so the blueprint
 * records the question itself. The revision a candidate met stays on `attempt_questions.version_id`,
 * written when the attempt opens, which is what a result is reproduced against.
 *
 * Each live slot is retargeted at a question of the bank it named, walked in position order so one bank's
 * slots land on different questions until it runs dry. A slot whose bank held nothing cannot name a
 * question, so it is dropped and its sitting reports no paper. No attempt, response or score is touched.
 *
 * SQLite cannot drop a column an inline foreign key references, so the table is rebuilt there; MySQL and
 * PostgreSQL take the constraint off first and drop the column in place.
 */
return new class extends Migration
{
    private const CHECK = 'exam_slots_valid';

    private const POSITION = 'exam_slots_exam_position_uq';

    private const BANK = 'exam_slots_draw_from_bank_id_foreign';

    public function up(): void
    {
        if (Schema::hasColumn('exam_slots', 'question_id')) {
            return;
        }

        $this->release();
        $this->addQuestion();
        $this->assignQuestions();
        $this->retireBank();
    }

    public function down(): void
    {
        throw new LogicException('A scheduled paper names its questions; the bank draw column is retired forward-only.');
    }

    /**
     * Drop the rule that a slot must name a bank, which is the rule the question column replaces.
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

    private function addQuestion(): void
    {
        Schema::table('exam_slots', function (Blueprint $table): void {
            $table->uuid('question_id')->nullable()->after('position');
        });
    }

    /**
     * Point every slot at a question of the bank it drew from, then refuse a slot that named nothing.
     */
    private function assignQuestions(): void
    {
        $banks = DB::table('exam_slots')->whereNotNull('draw_from_bank_id')->distinct()->pluck('draw_from_bank_id');
        foreach ($banks as $bank) {
            $this->fill($bank);
        }

        DB::table('exam_slots')->whereNull('question_id')->delete();
        $this->requireQuestion();
    }

    /**
     * @param  string  $bank  The bank a group of slots drew from.
     */
    private function fill(string $bank): void
    {
        $held = DB::table('questions')->where('bank_id', $bank)->orderBy('id')->pluck('id')->all();
        if ($held === []) {
            return;
        }

        $slots = DB::table('exam_slots')->whereNull('question_id')->where('draw_from_bank_id', $bank)->orderBy('position')->pluck('id');
        foreach ($slots as $step => $slot) {
            DB::table('exam_slots')->where('id', $slot)->update(['question_id' => $held[$step % count($held)]]);
        }
    }

    /**
     * A slot must name a question now. The rebuilt SQLite table declares it not null and holds the key
     * inline, so only the server engines take the rules as separate statements.
     */
    private function requireQuestion(): void
    {
        if ($this->isSqlite()) {
            $this->rebuild();

            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE exam_slots MODIFY question_id CHAR(36) NOT NULL');
        } else {
            DB::statement('ALTER TABLE exam_slots ALTER COLUMN question_id SET NOT NULL');
        }

        Schema::table('exam_slots', function (Blueprint $table): void {
            $table->foreign('question_id')->references('id')->on('questions');
        });
    }

    /**
     * Recreate the table without the bank column: a slot is a question with its own marks. SQLite index
     * names are database-wide, so the live table's index is dropped before the replacement is built.
     */
    private function rebuild(): void
    {
        Schema::table('exam_slots', function (Blueprint $table): void {
            $table->dropUnique(self::POSITION);
        });
        Schema::create('exam_slots_named', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('exam_id')->constrained('examinations');
            $table->integer('position');
            $table->foreignUuid('question_id')->constrained('questions');
            $table->decimal('points', 24, 8);
            $table->unique(['exam_id', 'position'], self::POSITION);
            $table->timestamps();
        });
        DB::statement('INSERT INTO exam_slots_named
            (id, exam_id, position, question_id, points, created_at, updated_at)
            SELECT id, exam_id, position, question_id, points, created_at, updated_at FROM exam_slots');
        Schema::drop('exam_slots');
        Schema::rename('exam_slots_named', 'exam_slots');
    }

    private function retireBank(): void
    {
        if ($this->isSqlite()) {
            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE exam_slots DROP FOREIGN KEY '.self::BANK);
        } else {
            DB::statement('ALTER TABLE exam_slots DROP CONSTRAINT '.self::BANK);
        }

        DB::statement('ALTER TABLE exam_slots DROP COLUMN draw_from_bank_id');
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
