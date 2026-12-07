<?php

namespace Tests\Feature\Admin;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\QuestionVersion;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

class CbtDeskWritesTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_officer_authors_and_revises_a_question_in_a_bank(): void
    {
        $version = $this->authorQuestion();
        $question = $version->question;

        $this->as($this->officer)->put("/admin/cbt/questions/{$question->id}", [
            'topic' => 'Basics',
            'kind' => 'mcq',
            'prompt' => 'Choose the safer answer',
            'options' => ['Unsafe', 'Safer'],
            'accepted' => 'Safer',
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/cbt');

        $this->assertSame(2, QuestionVersion::where('question_id', $question->id)->count());
        $this->assertSame('Original prompt', $version->fresh()->prompt);
        $this->as($this->officer)->getJson("/admin/cbt/banks/{$question->bank_id}")
            ->assertOk()
            ->assertJsonPath('topic', 'Basics')
            ->assertJsonPath('courseId', $this->offering->curriculumCourse->course_id)
            ->assertJsonPath('questions.0.revision', 2)
            ->assertJsonPath('questions.0.values.prompt', 'Choose the safer answer')
            ->assertJsonPath('questions.0.update', "/admin/cbt/questions/{$question->id}");

        $this->as($this->officer)->post('/admin/cbt/questions', [
            'topic' => 'Without a course',
            'kind' => 'essay',
            'prompt' => 'Discuss.',
        ])->assertSessionHasErrors('course');
    }

    public function test_officer_schedules_an_examination_once_and_it_is_audited(): void
    {
        $version = $this->authorQuestion();
        $item = $this->examItem();
        $payload = $this->officerSitting($item->id, [$version->question->bank_id]);

        $this->as($this->officer)->post('/admin/cbt/examinations', $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/cbt');

        $exam = Examination::sole();
        $this->assertSame('Mid-term', $item->fresh()->title);
        $this->assertSame('examinations:'.$exam->id, AuditLog::where('action', 'examination.scheduled')->sole()->subject_key);
        $this->as($this->officer)->post('/admin/cbt/examinations', $payload)->assertSessionHasErrors('item');
        $this->assertSame(1, Examination::count());

        $assignment = AssessmentItem::forceCreate([
            'gradebook_id' => $item->gradebook_id,
            'title' => 'Essay',
            'kind' => ItemKind::Assignment,
            'weight_percent' => '0',
            'maximum_score' => '10',
            'rubric' => null,
        ]);
        $this->as($this->officer)->post('/admin/cbt/examinations', $this->officerSitting($assignment->id, [$version->question->bank_id]))
            ->assertSessionHasErrors('item');
        $this->assertSame(1, Examination::count());

        $this->as($this->officer)->getJson("/admin/cbt/examinations/{$exam->id}")
            ->assertOk()
            ->assertJsonPath('title', 'Mid-term')
            ->assertJsonPath('maximum', '10')
            ->assertJsonPath('questions', 1)
            ->assertJsonMissingPath('draws')
            ->assertJsonPath('slots.0.kind', 'mcq')
            ->assertJsonPath('slots.0.question', 'Original prompt')
            ->assertJsonPath('slots.0.points', '10')
            ->assertJsonPath('attempts', [])
            ->assertJsonPath('policy.Observe visibility', false);
    }
}
