<?php

namespace Tests\Feature\Insights;

use Illuminate\Support\Str;

/**
 * The assessment surface of the departmental campus: a gradebook per offering, an examination still open with
 * one attempt and both a released and an unreleased score, a released result beside an unreleased one, and two
 * assignments of which only one submission has been marked. DEMO-CSC101-2026-1 is deliberately left to
 * AssessmentFixture so a test can add coursework to it without colliding on the unique gradebook.
 */
trait DepartmentalAssessments
{
    use CampusHandles;

    private function departmentalAssessments(): void
    {
        $policy = $this->record('grading_policies', ['name' => 'DEMO departmental', 'version' => 1, 'rounding_rule' => 'half_up']);

        foreach (['live', 'draft', 'archive'] as $handle) {
            $this->assessOffering($this->campus($handle), $policy, $this->lecturerFor($handle));
        }
    }

    private function assessOffering(string $offering, string $policy, string $marker): void
    {
        $book = $this->record('gradebooks', ['offering_id' => $offering, 'policy_id' => $policy]);
        $item = $this->record('assessment_items', [
            'gradebook_id' => $book, 'title' => 'End of session paper', 'kind' => 'exam',
            'weight_percent' => 60, 'maximum_score' => 100,
        ]);
        $exam = $this->record('examinations', [
            'item_id' => $item, 'opens_at' => now()->subDay(), 'closes_at' => now()->addDay(),
            'duration_seconds' => 3600, 'max_attempts' => 2, 'shuffle_options' => false,
        ]);
        $marked = $this->gradeSeat($offering, $policy, $item, $exam, $marker);
        $this->fileCoursework($offering, $book, $marked, $marker);
    }

    /** Releases one learner's score and result while the other learner's stay withheld, and returns the released pair. */
    private function gradeSeat(string $offering, string $policy, string $item, string $exam, string $marker): array
    {
        [$holder, $second] = $this->registeredSeats($offering);
        $this->attempt($exam, $holder);
        $this->score($item, $holder, 40, $marker, released: true);
        $this->score($item, $holder, 78, $marker, released: false, revision: 2);
        $this->score($item, $second, 60, $marker, released: true);
        $this->publishResult($policy, $holder, 71, 'A', released: true);
        $this->publishResult($policy, $second, 44, 'DRAFT', released: false);

        return $holder;
    }

    /** @return list<array{id: string, user: string}> the registered seats of the offering, learner code first */
    private function registeredSeats(string $offering): array
    {
        return array_values(array_filter($this->seats($offering), fn (array $seat): bool => $seat['registered']));
    }

    private function attempt(string $exam, array $seat): void
    {
        $this->record('examination_attempts', [
            'exam_id' => $exam, 'enrolment_id' => $seat['id'], 'ordinal' => 1, 'started_at' => now()->subHours(6),
            'expires_at' => now()->subHours(4), 'state' => 'submitted', 'submitted_at' => now()->subHours(5),
        ]);
    }

    private function score(string $item, array $seat, int $points, string $marker, bool $released, int $revision = 1, ?string $version = null): void
    {
        $this->record('assessment_scores', [
            'item_id' => $item, 'enrolment_id' => $seat['id'], 'revision' => $revision, 'points' => $points,
            'submission_version_id' => $version, 'reason' => 'Departmental fixture', 'changed_by' => $marker,
            'changed_at' => now(),
            'released_at' => $released ? now()->subDay() : null,
        ]);
    }

    private function publishResult(string $policy, array $seat, int $percent, string $grade, bool $released): void
    {
        $this->record('grades', [
            'policy_id' => $policy, 'enrolment_id' => $seat['id'], 'revision' => 1, 'total_percent' => $percent,
            'grade' => $grade, 'moderation_status' => $released ? 'approved' : 'pending',
            'approved_by' => $released ? $this->campus('officer') : null,
            'approved_at' => $released ? now()->subDay() : null,
            'published_at' => $released ? now()->subHour() : null,
        ]);
    }

    /** Two assignments: the learner filed on one, and only that filing has a mark against the version. */
    private function fileCoursework(string $offering, string $book, array $seat, string $marker): void
    {
        foreach (['Open task, nothing filed', 'Filed task, awaiting a mark'] as $index => $title) {
            $item = $this->record('assessment_items', [
                'gradebook_id' => $book, 'title' => $title, 'kind' => 'assignment',
                'weight_percent' => 20, 'maximum_score' => 50,
            ]);
            $assignment = $this->record('assignments', [
                'item_id' => $item, 'instructions' => 'Submit the workbook.', 'opens_at' => now()->subWeek(),
                'due_at' => now()->addDays(2), 'closes_at' => now()->addWeek(), 'accepted_formats' => '[]',
                'max_bytes' => 1048576, 'late_policy' => '{}', 'editable' => true, 'group_work' => false,
            ]);

            if ($index === 0) {
                continue;
            }

            $this->filedWork($assignment, $seat, $item, $marker);
        }
    }

    private function filedWork(string $assignment, array $seat, string $item, string $marker): void
    {
        $submission = $this->record('submissions', ['assignment_id' => $assignment, 'enrolment_id' => $seat['id']]);
        $version = $this->record('submission_versions', [
            'submission_id' => $submission, 'revision' => 1, 'receipt' => 'DEMO-'.Str::upper(Str::random(8)),
            'submitted_at' => now()->subDay(), 'submitted_by' => $seat['user'], 'body' => 'My workbook.',
        ]);
        $this->record('submission_recipients', ['version_id' => $version, 'enrolment_id' => $seat['id']]);
        $this->record('assessment_scores', [
            'item_id' => $item, 'enrolment_id' => $seat['id'], 'revision' => 1, 'points' => 35,
            'submission_version_id' => $version, 'reason' => 'Marked workbook', 'changed_by' => $marker,
            'changed_at' => now(),
            'released_at' => now()->subHour(),
        ]);
    }
}
