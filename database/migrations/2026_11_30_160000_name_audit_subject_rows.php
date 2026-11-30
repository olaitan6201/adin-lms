<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Historical trail entries named their subject with a bare UUID, so a reader could not tell
 * which table it belonged to. Prefix each action's rows with the table that stores them.
 */
return new class extends Migration
{
    /** @var array<string, string> action => the table whose row the subject names */
    private const ROWS = [
        'score.recorded' => 'assessment_scores',
        'score.moderated' => 'assessment_scores',
        'exam.question_awards' => 'assessment_scores',
        'assignment.configured' => 'assignments',
        'assignment.revised' => 'assignments',
        'exam.started' => 'examination_attempts',
        'exam.save_rejected' => 'examination_attempts',
        'exam.submitted' => 'examination_attempts',
        'examination.scheduled' => 'examinations',
        'exam.integrity_configured' => 'examinations',
        'exam.page_hidden' => 'examinations',
        'exam.signal_reviewed' => 'audit_logs',
        'exam.accommodation' => 'accommodations',
        'gradebook.activate' => 'gradebooks',
        'gradebook.amend' => 'gradebooks',
        'grade.calculated' => 'grades',
        'grade.correct' => 'grades',
        'grade.approve' => 'grades',
        'grade.export' => 'grades',
        'community.delivery.retried' => 'notification_deliveries',
        'community.lesson.prerequisite_changed' => 'modules',
        'community.lesson.prerequisite_reconciled' => 'audit_logs',
        'roster.registration.started' => 'enrolments',
        'feedback.granted' => 'users',
        'feedback.withdrawn' => 'users',
        'privacy.approved' => 'users',
        'privacy.executed' => 'users',
        'privacy.case_advanced' => 'privacy_case_files',
        'notifications.preferences.saved' => 'users',
        'notifications.test.queued' => 'users',
        'notifications.devices.signed_out' => 'users',
        'course.imported' => 'offerings',
        'course.exported' => 'offerings',
    ];

    public function up(): void
    {
        foreach (self::ROWS as $action => $table) {
            $this->qualify($action, $table);
        }

        // One action names two tables: the publication receipt carries results, the grade rows a revision.
        $this->qualify('grade.publish', 'gradebook_publications', fn (Builder $rows) => $rows->whereJsonContainsKey('details->results'));
        $this->qualify('grade.publish', 'grades', fn (Builder $rows) => $rows->whereJsonDoesntContainKey('details->results'));
    }

    public function down(): void
    {
        throw new LogicException('Audit subject keys are forward-only; qualified rows cannot be split back safely. Restore from backup instead.');
    }

    private function qualify(string $action, string $table, ?Closure $scope = null): void
    {
        $rows = DB::table('audit_logs')
            ->where('action', $action)
            ->where('subject_key', 'not like', '%:%');
        if ($scope !== null) {
            $scope($rows);
        }

        $prefix = DB::getDriverName() === 'sqlite'
            ? "'{$table}:' || subject_key"
            : "concat('{$table}:', subject_key)";

        $rows->update(['subject_key' => DB::raw($prefix)]);
    }
};
