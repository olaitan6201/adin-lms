<?php

namespace Tests\Feature;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\Examination;
use App\Models\Question;
use App\Models\QuestionVersion;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

/**
 * The same freeze seen from the lecturer desk: a bank the taught offering's sitting answers for refuses
 * the lecturer's add, revise and schedule-authoring doors, because the sitting has to reproduce its paper.
 */
class LecturerCbtBankFreezeTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_a_frozen_bank_refuses_every_lecturer_write_door(): void
    {
        $version = $this->authorQuestion();
        $item = $this->examItem();
        $this->scheduleThroughLecturer($item);
        $blueprint = AssessmentItem::forceCreate([
            'gradebook_id' => $item->gradebook_id,
            'title' => 'Resit',
            'kind' => ItemKind::Exam,
            'weight_percent' => '0',
            'maximum_score' => '10',
        ]);

        $this->as($this->marker)->put("/lecturer/cbt/questions/{$version->question_id}", $this->revision('Revised on a frozen bank'))
            ->assertSessionHasErrors('topic');
        $this->as($this->marker)->post('/lecturer/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            ...$this->revision('Added by topic into a frozen bank'),
        ])->assertSessionHasErrors('topic');
        $this->as($this->marker)->post('/lecturer/cbt/questions', [
            'bank' => $version->question->bank_id,
            ...$this->revision('Added by bank into a frozen bank'),
        ])->assertSessionHasErrors('topic');
        $this->as($this->marker)->post('/lecturer/cbt/examinations', [
            'item' => $blueprint->id,
            'title' => $blueprint->title,
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
            'duration_seconds' => 600,
            'max_attempts' => 1,
            'questions' => [['topic' => 'Basics', 'points' => '10', ...$this->revision('Authored at scheduling')]],
        ])->assertSessionHasErrors('topic');

        $this->assertSame(1, Question::count());
        $this->assertSame(1, QuestionVersion::count());
        $this->assertSame(1, Examination::count());
        $this->assertSame('Original prompt', $version->fresh()->prompt);
    }
}
