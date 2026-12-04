<?php

namespace Tests\Support;

use App\Enums\Assessment\ItemKind;
use App\Enums\Assessment\ModerationStatus;
use App\Enums\OfferingDeliveryMode;
use App\Enums\OfferingStatus;
use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\CurriculumCourse;
use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Models\GradingPolicy;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Submission;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionVersion;
use App\Models\TeachingAllocation;
use App\Models\User;
use Illuminate\Support\Carbon;

trait BuildsLecturerRecords
{
    private function offering(
        Semester $term,
        string $code,
        string $title,
        OfferingDeliveryMode $mode,
        OfferingStatus $status = OfferingStatus::Draft,
    ): Offering {
        $approval = $status === OfferingStatus::Published
            ? ['section' => 'A', 'approved_by' => User::factory()->create()->id, 'approved_at' => now()]
            : [];

        return Offering::factory()->create([
            'semester_id' => $term->id,
            'delivery_mode' => $mode->value,
            'status' => $status->value,
            'curriculum_course_id' => CurriculumCourse::factory()->create([
                'course_id' => Course::factory()->create(['code' => $code])->id,
                'title' => $title,
            ])->id,
        ] + $approval);
    }

    private function allocate(User $user, Lecturer $lecturer, Offering $offering): void
    {
        TeachingAllocation::factory()->create([
            'lecturer_id' => $lecturer->id,
            'offering_id' => $offering->id,
        ]);
        $this->artisan('authority:grant', [
            'user' => $user->id,
            'role' => 'lecturer',
            'scope' => 'offering:'.$offering->id,
        ])->assertSuccessful();
    }

    private function releasedGrade(Enrolment $enrolment, string $percent, int $revision, Carbon $published, User $approver): void
    {
        Grade::forceCreate([
            'enrolment_id' => $enrolment->id,
            'policy_id' => $this->policy()->id,
            'revision' => $revision,
            'total_percent' => $percent,
            'grade' => 'Recorded',
            'moderation_status' => ModerationStatus::Approved->value,
            'approved_by' => $approver->id,
            'approved_at' => $published,
            'published_at' => $published,
        ]);
    }

    private function policy(): GradingPolicy
    {
        return GradingPolicy::unguarded(fn (): GradingPolicy => GradingPolicy::firstOrCreate(
            ['name' => 'Overview fixture', 'version' => 1],
            ['rounding_rule' => 'none'],
        ));
    }

    private function gradebook(Offering $offering): Gradebook
    {
        return Gradebook::forceCreate([
            'offering_id' => $offering->id,
            'policy_id' => $this->policy()->id,
        ]);
    }

    private function assessmentItem(Gradebook $book, string $title, ItemKind $kind): AssessmentItem
    {
        return AssessmentItem::forceCreate([
            'gradebook_id' => $book->id,
            'title' => $title,
            'kind' => $kind->value,
            'weight_percent' => '50.00000000',
            'maximum_score' => '100.00000000',
        ]);
    }

    private function assignment(AssessmentItem $item): Assignment
    {
        return Assignment::forceCreate([
            'item_id' => $item->id,
            'instructions' => 'Write up the week.',
            'opens_at' => now()->subDays(10),
            'due_at' => now()->subDays(3),
            'closes_at' => now()->subDays(2),
            'accepted_formats' => ['pdf'],
            'max_bytes' => 1048576,
            'late_policy' => ['penalty_percent' => 10],
            'editable' => true,
            'group_work' => false,
        ]);
    }

    private function submission(Assignment $assignment, Enrolment $enrolment, Carbon $at, ?string $points = null): void
    {
        $submitter = (string) Student::query()->whereKey($enrolment->student_id)->value('user_id');
        $submission = Submission::forceCreate([
            'assignment_id' => $assignment->id,
            'enrolment_id' => $enrolment->id,
        ]);
        $version = SubmissionVersion::forceCreate([
            'submission_id' => $submission->id,
            'revision' => 1,
            'receipt' => 'OVW-'.$assignment->id.'-'.$enrolment->id,
            'submitted_at' => $at,
            'submitted_by' => $submitter,
            'body' => 'Fixture submission body.',
        ]);
        SubmissionRecipient::forceCreate([
            'version_id' => $version->id,
            'enrolment_id' => $enrolment->id,
        ]);
        if ($points === null) {
            return;
        }
        AssessmentScore::forceCreate([
            'item_id' => $assignment->item_id,
            'enrolment_id' => $enrolment->id,
            'revision' => 1,
            'points' => $points,
            'submission_version_id' => $version->id,
            'changed_by' => $submitter,
            'changed_at' => $at->copy()->addHour(),
            'reason' => 'Fixture mark',
        ]);
    }
}
