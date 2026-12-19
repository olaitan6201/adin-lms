<?php

namespace Tests\Feature\Student;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The chrome a paper adds for the candidate: the attempt facts it was opened under and the marks it carries. */
final class ExamPaperChromeTest extends StudentOverviewCase
{
    private const PROPS = ['attempt', 'questions', 'title', 'integrity', 'snapshot', 'seb'];

    private const ATTEMPT = ['id', 'expires_at', 'state', 'ordinal', 'max_attempts', 'total_marks', 'opens_at', 'closes_at'];

    private const QUESTION = ['id', 'kind', 'prompt', 'options', 'value', 'revision', 'marks'];

    /** The conditions the hall hands the paper: every switch it owns, sorted so the page can read them as one block. */
    private const HALL = ['auto_submit_on_breach', 'block_devtools', 'block_tab_switching', 'max_violations', 'observe_visibility', 'prevent_copy', 'prevent_print', 'record_snapshots', 'require_fullscreen', 'require_seb'];

    public function test_the_paper_keeps_its_pinned_props_and_adds_only_the_candidates_chrome(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->offeringId('DEMO-CSC101-2026-1');
        $seat = $this->enrolmentId($ada, $course);
        $exam = $this->sit($course, ['closes_at' => now()->addDays(2), 'max_attempts' => 2, 'security_policy' => '{"observe_visibility":true}']);
        $attempt = $this->sat($exam, $seat, 1, sent: false);
        $this->draw($course, $attempt, ['2.00000000', '0.50000000']);
        $paper = $this->props('/attempts/'.$attempt);
        $this->grant($exam, $seat, ['max_attempts' => 5, 'closes_at' => now()->addDays(9)->toIso8601String()]);
        $granted = $this->props('/attempts/'.$attempt);
        $sheet = (string) json_encode(array_intersect_key($paper, array_flip(self::PROPS)), JSON_THROW_ON_ERROR);

        $this->assertSame(self::PROPS, array_keys(array_intersect_key($paper, array_flip(self::PROPS))), 'The page still receives its own props, in the order it always did.');
        $this->assertSame(self::ATTEMPT, array_keys($paper['attempt']), 'The attempt block is the pinned three keys plus the five the candidate may be told.');
        $this->assertSame(self::QUESTION, array_keys($paper['questions'][0]));
        $this->assertSame([$attempt, 'active', '2026-11-26T13:00:00.000000Z', 'Mid-term'], [$paper['attempt']['id'], $paper['attempt']['state'], $paper['attempt']['expires_at'], $paper['title']], 'The pinned attempt values keep their names, order and shape.');
        $this->assertSame(self::HALL, array_keys($paper['integrity']), 'The hall states every switch it runs, in one fixed order.');
        $this->assertSame([1, 2, '2.5'], [$paper['attempt']['ordinal'], $paper['attempt']['max_attempts'], $paper['attempt']['total_marks']]);
        $this->assertSame(['2026-11-26T11:00:00+00:00', '2026-11-28T12:00:00+00:00'], [$paper['attempt']['opens_at'], $paper['attempt']['closes_at']]);
        $this->assertSame(['2', '0.5'], array_column($paper['questions'], 'marks'), 'The marks are the drawn paper\'s own, not the bank\'s current figures.');
        $this->assertSame([5, '2026-12-05T12:00:00+00:00'], [$granted['attempt']['max_attempts'], $granted['attempt']['closes_at']], 'The paper is read under the override it was opened with.');

        foreach (['marking_key', 'KEY_SECRET', 'seb_keys', 'seb_certificate', 'PRIVATE KEY', 'awarded_points', 'visibility_receipts', 'possible_points', 'violation_count', 'flagged_at', 'acknowledged_at', 'Well argued'] as $leak) {
            $this->assertStringNotContainsString($leak, $sheet);
        }
    }

    public function test_the_chrome_states_no_figure_the_candidate_has_not_been_given_and_survives_an_empty_paper(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->offeringId('DEMO-CSC101-2026-1');
        $exam = $this->sit($course, ['closes_at' => now()->addDays(2)]);
        $attempt = $this->sat($exam, $this->enrolmentId($ada, $course), 3, sent: false);
        $paper = $this->props('/attempts/'.$attempt);

        $this->assertSame([], $paper['questions']);
        $this->assertSame(self::ATTEMPT, array_keys($paper['attempt']));
        $this->assertSame([3, 1, '0'], [$paper['attempt']['ordinal'], $paper['attempt']['max_attempts'], $paper['attempt']['total_marks']]);
        $this->assertSame('2026-11-28T12:00:00+00:00', $paper['attempt']['closes_at']);
    }

    /** @param array<string, mixed> $changes The columns the chrome reads, defaulted to a paper open right now. */
    private function sit(string $offering, array $changes = []): string
    {
        $policy = DB::table('grading_policies')->value('id') ?: $this->record('grading_policies', ['name' => 'Chrome policy', 'version' => 1, 'rounding_rule' => 'half_up']);
        $book = DB::table('gradebooks')->where('offering_id', $offering)->value('id') ?: $this->record('gradebooks', ['offering_id' => $offering, 'policy_id' => $policy]);
        $item = $this->record('assessment_items', ['gradebook_id' => $book, 'title' => 'Mid-term', 'kind' => 'exam', 'weight_percent' => 20, 'maximum_score' => 100]);

        return $this->record('examinations', array_merge(['item_id' => $item, 'opens_at' => now()->subHour(), 'closes_at' => now()->addDay(),
            'duration_seconds' => 3600, 'max_attempts' => 1, 'shuffle_options' => false], $changes));
    }

    /** A paper this learner is sitting, submitted unless the caller says otherwise. */
    private function sat(string $exam, string $seat, int $ordinal, bool $sent = true): string
    {
        return $this->record('examination_attempts', ['exam_id' => $exam, 'enrolment_id' => $seat, 'ordinal' => $ordinal,
            'started_at' => now()->subHour(), 'expires_at' => now()->addHour(), 'submitted_at' => $sent ? now() : null,
            'state' => $sent ? 'submitted' : 'active']);
    }

    /** @param list<string> $points The drawn paper, one question per mark, with a key the candidate must not see. */
    private function draw(string $offering, string $attempt, array $points): void
    {
        $course = (string) DB::table('offerings as o')->join('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')->where('o.id', $offering)->value('cc.course_id');
        $bank = $this->record('question_banks', ['course_id' => $course, 'topic' => 'Chrome basics']);
        $question = $this->record('questions', ['bank_id' => $bank]);

        foreach ($points as $step => $point) {
            $version = $this->record('question_versions', ['question_id' => $question, 'revision' => $step + 1, 'kind' => 'mcq',
                'prompt' => 'Pick one.', 'options' => '["Unsafe","Safe"]', 'marking_key' => '{"accepted":"KEY_SECRET"}']);
            $this->record('attempt_questions', ['attempt_id' => $attempt, 'position' => $step + 1, 'version_id' => $version,
                'option_order' => '["Unsafe","Safe"]', 'possible_points' => $point]);
        }
    }

    /** The officer's override for one learner on one paper, replacing any earlier one. */
    private function grant(string $exam, string $seat, array $overrides): void
    {
        DB::table('accommodations')->where('exam_id', $exam)->where('enrolment_id', $seat)->delete();
        $this->record('accommodations', ['exam_id' => $exam, 'enrolment_id' => $seat, 'overrides' => json_encode($overrides),
            'approved_by' => (string) User::where('email', 'officer@demo.example.test')->value('id')]);
    }

    /** @return array<string, mixed> A page's own props as the browser receives them, so order and instant shape are pinned. */
    private function props(string $path): array
    {
        return json_decode((string) json_encode($this->data($path), JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR);
    }
}
