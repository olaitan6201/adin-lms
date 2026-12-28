<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Six lookups the desks run on their hottest paths, and two bounds the marking code already refuses.
 *
 * Each index below answers a read that the schema could only reach by walking a wider set. The recent-activity
 * walks order the audit trail by `occurred_at, id`, which the existing indexes lead with an actor, an attempt or a
 * subject, so the sort had no index to read in and every desk listing cost a filesort over the whole trail. The two
 * quality crowns filter an action and group by subject, which the trail had no index beginning with. A cohort's
 * newest mark per lesson is a `min(completed_at)` asked inside a module loop, and the live-session panel orders one
 * account's sessions by the moment they were last seen: both had an index on the leading column alone, so the
 * second column arrived by row lookup rather than from the index. Where a foreign key gave a table that leading
 * index — MySQL indexes a foreign key by itself and PostgreSQL does not — the pair is still wanted, since it is the
 * second column that the walk reads and the single-column index cannot carry it.
 *
 * The bounds are the ones the write paths already enforce in code — `ScoreLedger` refuses a negative mark and
 * `GradeCalculation` only totals weights that come to a hundred — recorded below the application so a future writer
 * cannot place a score no learner can have. Server engines take them as CHECK constraints; SQLite cannot add one by
 * ALTER, so it gets the trigger the schema's other rules use and the suite enforces the same bound.
 *
 * Deliberately absent: an index on `(exam_id, started_at)`, because no read filters an exam and orders by its
 * start — the attempt window walk uses the `started_at` index alone; and a unique on
 * `(academic_session_id, version)`, because cohorts inside one session number their overrides separately, so the
 * pair repeats by design.
 */
return new class extends Migration
{
    private const POINTS = 'assessment_scores_points_nonnegative';

    private const PERCENT = 'grades_total_percent_bounds';

    /** @var array<string, list<string>> table => its new composite indexes */
    private const LOOKUPS = [
        'lesson_progress' => ['lesson_progress_module_completed_idx'],
        'announcements' => ['announcements_offering_published_idx'],
        'audit_logs' => ['audit_logs_action_subject_idx', 'audit_logs_occurred_id_idx'],
        'auth_sessions' => ['auth_sessions_user_seen_idx'],
        'attendance' => ['attendance_recorder_moment_idx'],
    ];

    public function up(): void
    {
        $this->index('lesson_progress', ['module_id', 'completed_at'], 'lesson_progress_module_completed_idx');
        $this->index('announcements', ['offering_id', 'published_at'], 'announcements_offering_published_idx');
        $this->index('audit_logs', ['action', 'subject_key'], 'audit_logs_action_subject_idx');
        $this->index('audit_logs', ['occurred_at', 'id'], 'audit_logs_occurred_id_idx');
        $this->index('auth_sessions', ['user_id', 'last_seen'], 'auth_sessions_user_seen_idx');
        $this->index('attendance', ['recorded_by', 'recorded_at'], 'attendance_recorder_moment_idx');
        $this->seal(self::POINTS, 'assessment_scores', 'points >= 0', 'NEW.points < 0', 'Marked points cannot be negative');
        $this->seal(self::PERCENT, 'grades', 'total_percent >= 0 AND total_percent <= 100', 'NEW.total_percent < 0 OR NEW.total_percent > 100', 'A percentage total lies between nil and a hundred');
    }

    public function down(): void
    {
        foreach (self::LOOKUPS as $table => $names) {
            foreach ($names as $name) {
                $this->drop($table, $name);
            }
        }

        $this->release(self::POINTS, 'assessment_scores');
        $this->release(self::PERCENT, 'grades');
    }

    /**
     * The index over these columns, unless the table already answers this lookup under this name.
     *
     * @param  list<string>  $columns
     */
    private function index(string $on, array $columns, string $name): void
    {
        if (Schema::hasIndex($on, $name)) {
            return;
        }

        Schema::table($on, function (Blueprint $table) use ($columns, $name): void {
            $table->index($columns, $name);
        });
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

    /**
     * The bound as the engine can hold it: a constraint on a server, a pair of triggers on SQLite.
     */
    private function seal(string $rule, string $table, string $condition, string $refusal, string $message): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$rule} CHECK ({$condition})");

            return;
        }

        foreach (['INSERT', 'UPDATE'] as $event) {
            DB::statement("CREATE TRIGGER {$rule}_{$event} BEFORE {$event} ON {$table}
                WHEN {$refusal} BEGIN SELECT RAISE(ABORT, '{$message}'); END");
        }
    }

    private function release(string $rule, string $table): void
    {
        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $event) {
                DB::statement("DROP TRIGGER IF EXISTS {$rule}_{$event}");
            }

            return;
        }

        $mysql = DB::getDriverName() === 'mysql' && ! DB::connection()->isMaria();
        $verb = $mysql ? 'DROP CHECK' : 'DROP CONSTRAINT';
        DB::statement("ALTER TABLE {$table} {$verb} {$rule}");
    }
};
