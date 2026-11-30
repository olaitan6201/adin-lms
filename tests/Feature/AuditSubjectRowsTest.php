<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

/**
 * Entries written with a bare UUID could not be traced back to a table, so the migration has to
 * give each action's historical rows the prefix of the table that stores their subject.
 */
class AuditSubjectRowsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string> one historical action per table that holds a subject row */
    private const SAMPLES = [
        'score.recorded' => 'assessment_scores',
        'assignment.revised' => 'assignments',
        'exam.submitted' => 'examination_attempts',
        'exam.page_hidden' => 'examinations',
        'exam.signal_reviewed' => 'audit_logs',
        'exam.accommodation' => 'accommodations',
        'gradebook.amend' => 'gradebooks',
        'grade.calculated' => 'grades',
        'community.delivery.retried' => 'notification_deliveries',
        'community.lesson.prerequisite_changed' => 'modules',
        'roster.registration.started' => 'enrolments',
        'feedback.withdrawn' => 'users',
        'privacy.case_advanced' => 'privacy_case_files',
        'course.exported' => 'offerings',
    ];

    public function test_bare_subjects_are_prefixed_with_the_table_that_stores_them(): void
    {
        $expected = [];
        foreach (self::SAMPLES as $action => $table) {
            $record = (string) Str::uuid();
            $this->trail($action, $record);
            $expected[] = $table.':'.$record;
        }
        sort($expected);

        $this->migration()->up();

        $this->assertSame($expected, $this->keys());
    }

    public function test_a_publication_receipt_and_a_grade_row_are_split_by_their_payload(): void
    {
        $grade = (string) Str::uuid();
        $publication = (string) Str::uuid();
        $this->trail('grade.publish', $grade, ['revision' => 2]);
        $this->trail('grade.publish', $publication, ['results' => 12]);

        $this->migration()->up();

        $this->assertSame(
            ['gradebook_publications:'.$publication, 'grades:'.$grade],
            $this->keys(),
        );
    }

    public function test_rows_that_already_name_a_table_or_no_row_are_left_alone(): void
    {
        $keys = [
            'offerings:'.Str::uuid()->toString(),
            'feed:registrations',
            'branding.identity',
            'DRILL-02',
        ];
        foreach ($keys as $key) {
            $this->trail('audit.keeper', $key);
        }
        sort($keys);

        $this->migration()->up();

        $this->assertSame($keys, $this->keys());
    }

    public function test_the_rewrite_keeps_the_rest_of_a_moved_entry(): void
    {
        $record = (string) Str::uuid();
        $at = now()->subMinute(4);
        AuditLog::forceCreate([
            'subject_key' => $record,
            'action' => 'score.recorded',
            'occurred_at' => $at,
            'details' => ['reason' => 'marker correction'],
        ]);

        $this->migration()->up();

        $entry = AuditLog::where('action', 'score.recorded')->sole();
        $this->assertSame('assessment_scores:'.$record, $entry->subject_key);
        $this->assertSame($at->toIso8601String(), $entry->occurred_at->toIso8601String());
        $this->assertSame('marker correction', $entry->details['reason']);
    }

    public function test_the_rewrite_can_be_replayed_after_a_partial_run(): void
    {
        $record = (string) Str::uuid();
        $this->trail('exam.started', $record);
        $migration = $this->migration();

        $migration->up();
        $migration->up();

        $this->assertSame(['examination_attempts:'.$record], $this->keys());
    }

    public function test_rollback_refuses_to_strip_the_table_prefixes_again(): void
    {
        try {
            $this->migration()->down();
            $this->fail('Expected a forward-only migration.');
        } catch (LogicException $error) {
            $this->assertStringContainsString('forward-only', $error->getMessage());
        }
    }

    /** @param array<string, int|string>|null $details */
    private function trail(string $action, string $key, ?array $details = null): void
    {
        AuditLog::forceCreate([
            'actor_id' => null,
            'subject_key' => $key,
            'action' => $action,
            'occurred_at' => now(),
            'details' => $details,
        ]);
    }

    /** @return list<string> */
    private function keys(): array
    {
        $keys = AuditLog::orderBy('id')->pluck('subject_key')->all();
        sort($keys);

        return array_values($keys);
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_11_30_160000_name_audit_subject_rows.php');
    }
}
