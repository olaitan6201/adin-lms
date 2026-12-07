<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The exam-hall fixtures a learner seat reads: a paper on an offering, a sitting on it, the officer's
 * override for that seat, and the marking/key rows the hall must never repeat back.
 * Use inside a class that extends Tests\Feature\Student\StudentOverviewCase, which supplies the demo
 * campus, the clock and the record()/offeringId()/enrolmentId() readers.
 */
trait BuildsExamHall
{
    /** @param array<string, mixed> $changes The paper columns the hall reads, defaulted to a window open now. */
    protected function sit(string $offering, string $title, array $changes = []): string
    {
        $item = $this->record('assessment_items', ['gradebook_id' => $this->book($offering), 'title' => $title,
            'kind' => 'exam', 'weight_percent' => 60, 'maximum_score' => 100, 'rubric' => '["KEY_SECRET rubric"]']);

        return $this->record('examinations', array_merge(['item_id' => $item, 'opens_at' => now()->subHour(),
            'closes_at' => now()->addDay(), 'duration_seconds' => 3600, 'max_attempts' => 1,
            'shuffle_options' => false, 'security_policy' => '{"observe_visibility":true}'], $changes));
    }

    /** A sitting this learner holds on the paper; returns the attempt id so a row can be pinned to it. */
    protected function sat(string $exam, string $seat, int $ordinal, bool $sent = true): string
    {
        return $this->record('examination_attempts', ['exam_id' => $exam, 'enrolment_id' => $seat,
            'ordinal' => $ordinal, 'started_at' => now()->subHour(), 'expires_at' => now()->addHour(),
            'submitted_at' => $sent ? now() : null, 'state' => $sent ? 'submitted' : 'active']);
    }

    /** The officer's override for one learner on one paper, replacing any earlier one; none when empty. */
    protected function grant(string $exam, string $seat, array $overrides): void
    {
        DB::table('accommodations')->where('exam_id', $exam)->where('enrolment_id', $seat)->delete();

        if ($overrides !== []) {
            $this->record('accommodations', ['exam_id' => $exam, 'enrolment_id' => $seat,
                'approved_by' => (string) User::where('email', 'officer@demo.example.test')->value('id'),
                'overrides' => json_encode($overrides)]);
        }
    }

    /** A drawn question carrying a real marking key, plus the integrity receipt on the attempt. */
    protected function drawn(string $exam, string $attempt, string $offering): void
    {
        $course = (string) DB::table('offerings as o')
            ->join('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->where('o.id', $offering)->value('cc.course_id');
        $bank = $this->record('question_banks', ['course_id' => $course, 'topic' => 'Hall deny-list']);
        $question = $this->record('questions', ['bank_id' => $bank]);
        $version = $this->record('question_versions', ['question_id' => $question, 'revision' => 1,
            'kind' => 'mcq', 'prompt' => 'Pick one.', 'options' => '["Unsafe","Safe"]',
            'marking_key' => '{"accepted":"KEY_SECRET"}']);
        $this->record('attempt_questions', ['attempt_id' => $attempt, 'position' => 1, 'version_id' => $version,
            'option_order' => '["Unsafe","Safe"]', 'possible_points' => '4.00000000']);
        DB::table('examination_attempts')->where('id', $attempt)
            ->update(['visibility_receipts' => '{"signal":"PRIVATE_VISIBILITY_SENTINEL"}']);
    }

    /** A mark the office has already released for this learner, present only so the hall can refuse it. */
    protected function marked(string $exam, string $seat): void
    {
        $item = (string) DB::table('examinations')->where('id', $exam)->value('item_id');
        $this->record('assessment_scores', ['item_id' => $item, 'enrolment_id' => $seat, 'revision' => 1,
            'points' => 71, 'reason' => 'Hall grading reason', 'changed_at' => now()->subHour(),
            'released_at' => now()->subHour(), 'feedback' => 'Well argued']);
    }

    /** A Registered seat on an offering this learner does not already hold. */
    protected function enrol(User $learner, string $offering): string
    {
        return $this->record('enrolments', ['offering_id' => $offering, 'student_id' => $learner->student->id,
            'status' => 'registered', 'source_revision' => 1]);
    }

    /** The one gradebook an offering can carry, created on first use against the campus policy. */
    protected function book(string $offering): string
    {
        $policy = DB::table('grading_policies')->value('id')
            ?: $this->record('grading_policies', ['name' => 'Hall policy', 'version' => 1, 'rounding_rule' => 'half_up']);

        return DB::table('gradebooks')->where('offering_id', $offering)->value('id')
            ?: $this->record('gradebooks', ['offering_id' => $offering, 'policy_id' => $policy]);
    }
}
