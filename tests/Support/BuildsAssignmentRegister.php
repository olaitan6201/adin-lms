<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The learner's own hand-in trail: an assignment on an offering, a version with its file, and a mark the
 * office has or has not released.
 * Use inside a class that extends Tests\Feature\Student\StudentOverviewCase, which supplies the demo
 * campus, the clock and the record()/enrolmentId() readers.
 */
trait BuildsAssignmentRegister
{
    /** @param array<string, mixed> $overrides An assignment on an offering, with the columns the register reads. */
    protected function set(string $offering, string $title, array $overrides = []): string
    {
        $item = $this->record('assessment_items', ['gradebook_id' => $this->book($offering), 'title' => $title,
            'kind' => 'assignment', 'weight_percent' => 20, 'maximum_score' => 100]);
        $defaults = ['item_id' => $item, 'opens_at' => now()->subWeek(), 'due_at' => now()->addDays(3),
            'closes_at' => now()->addDays(5), 'instructions' => 'Answer every part.',
            'accepted_formats' => '["pdf","docx"]', 'max_bytes' => 20971520, 'issue_receipt' => true,
            'late_policy' => '{"allow":true,"penalty_percent":10}', 'editable' => true, 'group_work' => false];

        return $this->record('assignments', array_merge($defaults, $overrides));
    }

    /** The one gradebook an offering can carry, created on first use against the campus policy. */
    protected function book(string $offering): string
    {
        $policy = DB::table('grading_policies')->value('id')
            ?: $this->record('grading_policies', ['name' => 'Register policy', 'version' => 1, 'rounding_rule' => 'half_up']);

        return DB::table('gradebooks')->where('offering_id', $offering)->value('id')
            ?: $this->record('gradebooks', ['offering_id' => $offering, 'policy_id' => $policy]);
    }

    /**
     * This learner's own version and recipient row, plus the uploaded file when the hand-in carries one.
     * A null name leaves a written answer with no file, the shape the demo campus holds.
     *
     * @return string the version id
     */
    protected function send(string $assignment, string $enrolment, User $learner, mixed $at, ?string $name = 'work.pdf'): string
    {
        $submission = $this->record('submissions', ['assignment_id' => $assignment, 'enrolment_id' => $enrolment]);
        $version = $this->record('submission_versions', ['submission_id' => $submission, 'revision' => 1,
            'receipt' => (string) Str::uuid7(), 'submitted_at' => $at, 'submitted_by' => $learner->id]);
        $this->record('submission_recipients', ['version_id' => $version, 'enrolment_id' => $enrolment]);

        if ($name === null) {
            return $version;
        }

        $file = $this->record('files', ['object_key' => 'assessments/private/'.$version, 'filename' => $name,
            'media_type' => 'application/pdf', 'size_bytes' => 1400000, 'checksum' => hash('sha256', $name),
            'validation_status' => 'clean']);
        $this->record('submission_files', ['version_id' => $version, 'file_id' => $file]);

        return $version;
    }

    /** A second file on a version this learner already handed in. */
    protected function attach(string $version, string $name, int $bytes): void
    {
        $file = $this->record('files', ['object_key' => 'assessments/private/'.$version.'-'.$name,
            'filename' => $name, 'media_type' => 'application/pdf', 'size_bytes' => $bytes,
            'checksum' => hash('sha256', $name), 'validation_status' => 'clean']);
        $this->record('submission_files', ['version_id' => $version, 'file_id' => $file]);
    }

    /** A mark for this enrolment, released when the caller says so and held back otherwise. */
    protected function mark(string $assignment, string $enrolment, int $points, ?string $released, ?string $feedback = null): void
    {
        $item = DB::table('assignments')->where('id', $assignment)->value('item_id');
        $this->record('assessment_scores', ['item_id' => $item, 'enrolment_id' => $enrolment, 'revision' => 1,
            'points' => $points, 'reason' => 'Register fixture', 'changed_at' => now(),
            'released_at' => $released, 'feedback' => $feedback]);
    }

    protected function tunde(): User
    {
        return User::where('email', 'tunde@demo.example.test')->firstOrFail();
    }
}
