<?php

namespace Tests\Support;

use App\Enums\Assessment\ItemKind;
use App\Enums\Assessment\RoundingRule;
use App\Enums\OfferingStatus;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\CurriculumCourse;
use App\Models\Enrolment;
use App\Models\Examination;
use App\Models\ExamSlot;
use App\Models\Gradebook;
use App\Models\GradingPolicy;
use App\Models\Offering;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use App\Models\Semester;
use App\Models\User;

trait BuildsOfferingAssessments
{
    private Offering $offering;

    private Enrolment $learner;

    private Gradebook $book;

    private function buildOfferingAssessments(): void
    {
        $this->offering = Offering::factory()->create([
            'status' => OfferingStatus::Published,
            'curriculum_course_id' => CurriculumCourse::factory(),
            'semester_id' => Semester::factory(), 'section' => 'A', 'delivery_mode' => 'online',
            'approved_by' => User::factory(), 'approved_at' => now(),
        ]);
        $this->learner = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $policy = GradingPolicy::forceCreate([
            'name' => 'Offering availability', 'version' => 1, 'rounding_rule' => RoundingRule::HalfUp,
        ]);
        $this->book = Gradebook::forceCreate(['offering_id' => $this->offering->id, 'policy_id' => $policy->id]);
    }

    private function availabilityExam(): Examination
    {
        $exam = Examination::forceCreate([
            'item_id' => $this->availabilityItem(ItemKind::Exam)->id,
            'opens_at' => now()->subHour(), 'closes_at' => now()->addHour(),
            'duration_seconds' => 600, 'max_attempts' => 2,
            'shuffle_questions' => false, 'shuffle_options' => false,
        ]);
        $bank = QuestionBank::forceCreate([
            'course_id' => $this->offering->curriculumCourse->course_id, 'topic' => 'Availability',
        ]);
        $question = Question::forceCreate(['bank_id' => $bank->id]);
        QuestionVersion::forceCreate([
            'question_id' => $question->id, 'revision' => 1, 'kind' => 'mcq',
            'prompt' => 'Choose two.', 'options' => ['One', 'Two'], 'marking_key' => ['accepted' => ['Two']],
        ]);
        ExamSlot::forceCreate(['exam_id' => $exam->id, 'position' => 1, 'question_id' => $question->id, 'points' => '10']);

        return $exam;
    }

    private function availabilityAssignment(): Assignment
    {
        return Assignment::forceCreate([
            'item_id' => $this->availabilityItem(ItemKind::Assignment)->id, 'instructions' => 'Submit your answer.',
            'opens_at' => now()->subHour(), 'due_at' => now()->addHour(), 'closes_at' => now()->addHour(),
            'accepted_formats' => ['txt'], 'max_bytes' => 10000, 'late_policy' => ['allow' => false],
            'editable' => true, 'group_work' => false, 'issue_receipt' => true,
        ]);
    }

    private function availabilityItem(ItemKind $kind): AssessmentItem
    {
        return AssessmentItem::forceCreate([
            'gradebook_id' => $this->book->id, 'title' => 'Availability', 'kind' => $kind,
            'weight_percent' => '100', 'maximum_score' => '10',
        ]);
    }
}
