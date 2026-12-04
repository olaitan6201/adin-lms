<?php

namespace Tests\Support;

use App\Enums\Assessment\ItemKind;
use App\Enums\Assessment\ModerationStatus;
use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Models\GradingPolicy;
use App\Models\Offering;
use App\Models\Student;
use App\Models\User;

/**
 * The ACC302 gradebook records: five weighted items, a learner on the offering roster and the score
 * and result rows those fixtures need. Every write goes through forceCreate so the fixtures describe
 * the stored revision explicitly.
 */
trait BuildsGradebookRecords
{
    /** @return array<string, AssessmentItem> */
    private function gradebookItems(Gradebook $book): array
    {
        $rows = [
            'assignment' => ['Assignments and quizzes', ItemKind::Assignment, '20'],
            'participation' => ['Participation', ItemKind::Attendance, '10'],
            'midterm' => ['Mid-term', ItemKind::Manual, '20'],
            'practical' => ['Practical', ItemKind::Continuous, '10'],
            'final' => ['Final', ItemKind::Exam, '40'],
        ];

        return collect($rows)->mapWithKeys(fn (array $row, string $key): array => [
            $key => AssessmentItem::forceCreate([
                'gradebook_id' => $book->id,
                'title' => $row[0],
                'kind' => $row[1]->value,
                'weight_percent' => $row[2],
                'maximum_score' => $row[2],
            ]),
        ])->all();
    }

    private function gradebookLearner(Offering $offering, string $name, string $matric): Enrolment
    {
        return Enrolment::factory()->create([
            'offering_id' => $offering->id,
            'student_id' => Student::factory()->create([
                'user_id' => User::factory()->create(['full_name' => $name])->id,
                'matric_number' => $matric,
            ])->id,
        ]);
    }

    private function gradebookMark(
        AssessmentItem $item,
        Enrolment $enrolment,
        string $points,
        User $author,
        string $reason,
    ): AssessmentScore {
        $revision = 1 + AssessmentScore::where('item_id', $item->id)->where('enrolment_id', $enrolment->id)->max('revision');

        return AssessmentScore::forceCreate([
            'item_id' => $item->id,
            'enrolment_id' => $enrolment->id,
            'revision' => $revision,
            'points' => $points,
            'changed_by' => $author->id,
            'changed_at' => now()->subDays(5 - $revision),
            'reason' => $reason,
        ]);
    }

    private function gradebookResult(
        Enrolment $enrolment,
        GradingPolicy $policy,
        string $percent,
        string $grade,
        ModerationStatus $status,
        ?User $approver = null,
        ?\DateTimeInterface $released = null,
    ): Grade {
        return Grade::forceCreate([
            'enrolment_id' => $enrolment->id,
            'policy_id' => $policy->id,
            'revision' => 1,
            'total_percent' => $percent,
            'grade' => $grade,
            'moderation_status' => $status->value,
            'approved_by' => $approver?->id,
            'approved_at' => $approver === null ? null : ($released === null ? now()->subDay() : now()->subDays(4)),
            'published_at' => $released,
        ]);
    }
}
