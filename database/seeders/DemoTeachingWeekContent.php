<?php

namespace Database\Seeders;

use App\Enums\Assessment\ModerationStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\AssessmentScore;
use App\Models\Assignment;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\GradeBoundary;
use App\Models\GradingPolicy;
use App\Models\Offering;
use App\Models\Submission;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionVersion;
use App\Models\User;
use App\Services\Assessment\AdmissionSets;
use App\Services\Assessment\ComponentPresets;
use Illuminate\Support\Carbon;

/**
 * Extended lecturer-dashboard content for the populated demo campus: submission
 * versions, some marked and some open, the peer reviews the handed-in work drew, released grades
 * and scheduled classes.
 */
final class DemoTeachingWeekContent
{
    public function seed(Offering $first, Assignment $firstAssignment, GradingPolicy $firstPolicy, Offering $second, Assignment $secondAssignment, GradingPolicy $secondPolicy, User $submitter): void
    {
        $this->marking($first, $firstAssignment, $submitter, [
            ['at' => now()->subDays(5), 'points' => '8.00000000'],
            ['at' => now()->subDays(4), 'points' => '6.50000000'],
            ['at' => now()->subHours(30), 'points' => null],
            ['at' => now()->subHours(20), 'points' => null],
            ['at' => now()->subHours(2), 'points' => null],
        ]);
        $this->marking($second, $secondAssignment, $submitter, [
            ['at' => now()->subDays(6), 'points' => '7.00000000'],
            ['at' => now()->subDays(2), 'points' => null],
            ['at' => now()->subHours(5), 'points' => null],
            ['at' => now()->subHour(), 'points' => null],
        ]);
        $this->grades($first, $firstPolicy, $submitter);
        $this->grades($second, $secondPolicy, $submitter);
        app(DemoPeerReviews::class)->pair($firstAssignment);
        $this->classes($first);
    }

    /** @param list<array{at: Carbon, points: ?string}> $plan */
    private function marking(Offering $course, Assignment $assignment, User $submitter, array $plan): void
    {
        $enrolments = Enrolment::query()
            ->with('student')
            ->where('offering_id', $course->id)
            ->where('status', EnrolmentStatus::Registered->value)
            ->orderBy('id')
            ->take(count($plan))
            ->get();

        foreach ($enrolments->values() as $index => $enrolment) {
            $submission = Submission::firstOrCreate([
                'assignment_id' => $assignment->id,
                'enrolment_id' => $enrolment->id,
            ]);
            $version = SubmissionVersion::firstOrCreate([
                'submission_id' => $submission->id,
                'revision' => 1,
            ], [
                'receipt' => 'DEMO-'.$course->external_offering_id.'-'.$enrolment->id,
                'submitted_at' => $plan[$index]['at'],
                'submitted_by' => $enrolment->student?->user_id ?? $submitter->id,
                'body' => 'Submitted work for the lecturer dashboard fixture.',
            ]);
            SubmissionRecipient::firstOrCreate([
                'version_id' => $version->id,
                'enrolment_id' => $enrolment->id,
            ]);
            if ($plan[$index]['points'] !== null) {
                AssessmentScore::firstOrCreate([
                    'item_id' => $assignment->item_id,
                    'enrolment_id' => $enrolment->id,
                    'revision' => 1,
                ], [
                    'points' => $plan[$index]['points'],
                    'submission_version_id' => $version->id,
                    'changed_by' => $submitter->id,
                    'changed_at' => $plan[$index]['at']->copy()->addDay(),
                    'reason' => 'Mark recorded for the lecturer dashboard fixture.',
                ]);
            }
        }
    }

    private function grades(Offering $course, GradingPolicy $policy, User $approver): void
    {
        $enrolments = Enrolment::query()
            ->where('offering_id', $course->id)
            ->where('status', EnrolmentStatus::Registered->value)
            ->orderBy('id')
            ->get();
        $sets = app(AdmissionSets::class)->forEnrolments($enrolments);
        $target = (int) ceil($enrolments->count() * 2 / 3);

        foreach ($enrolments->take($target)->values() as $index => $enrolment) {
            $cohortId = $sets[$enrolment->id]->id ?? null;
            $this->grade($enrolment, $policy, $cohortId, $approver, 1, 50 + ($index * 7) % 41, now()->subWeeks($index % 6)->subDay());
            if ($index < 2) {
                $this->grade($enrolment, $policy, $cohortId, $approver, 2, 55 + ($index * 7) % 36, now()->subDays($index + 1));
            }
        }
    }

    private function grade(Enrolment $enrolment, GradingPolicy $policy, ?string $cohortId, User $approver, int $revision, int $percent, Carbon $published): void
    {
        Grade::updateOrCreate([
            'enrolment_id' => $enrolment->id,
            'revision' => $revision,
        ], [
            'policy_id' => $policy->id,
            'total_percent' => sprintf('%d.00000000', $percent),
            'grade' => $this->gradeLabel($policy, $cohortId, $percent),
            'moderation_status' => ModerationStatus::Approved->value,
            'approved_by' => $approver->id,
            'approved_at' => $published,
            'published_at' => $published,
        ]);
    }

    private function gradeLabel(GradingPolicy $policy, ?string $cohortId, int $percent): string
    {
        $rows = GradeBoundary::query()->where('policy_id', $policy->id);

        $grade = $cohortId === null ? null : (clone $rows)
            ->where('entry_cohort_id', $cohortId)
            ->where('minimum_percent', '<=', $percent)
            ->orderByDesc('minimum_percent')
            ->value('grade');
        if ($grade !== null) {
            return (string) $grade;
        }

        $grade = (clone $rows)
            ->whereNull('entry_cohort_id')
            ->where('minimum_percent', '<=', $percent)
            ->orderByDesc('minimum_percent')
            ->value('grade');
        if ($grade !== null) {
            return (string) $grade;
        }

        foreach (ComponentPresets::boundaries() as $band) {
            if ($percent >= (int) $band['minimum']) {
                return $band['grade'];
            }
        }

        return '';
    }

    private function classes(Offering $course): void
    {
        ClassSession::firstOrCreate(['offering_id' => $course->id, 'title' => 'Recorded lecture'], [
            'status' => ClassStatus::Scheduled,
            'starts_at' => now()->subDay()->setTime(9, 0),
            'ends_at' => now()->subDay()->setTime(10, 0),
        ]);
        ClassSession::firstOrCreate(['offering_id' => $course->id, 'title' => 'Problem-solving workshop'], [
            'status' => ClassStatus::Scheduled,
            'starts_at' => now()->addDays(2)->setTime(9, 0),
            'ends_at' => now()->addDays(2)->setTime(10, 30),
        ]);
    }
}
