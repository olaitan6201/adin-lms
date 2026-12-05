<?php

namespace Tests\Feature;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

class LecturerCbtWritesTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_a_lecturer_authors_a_bank_and_schedules_the_sitting_without_the_permission(): void
    {
        $this->as($this->marker)->post('/lecturer/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Lecturer basics',
            'kind' => 'mcq',
            'prompt' => 'Choose the safer answer',
            'options' => "Unsafe\nSafer",
            'accepted' => 'Safer',
        ])->assertSessionHasNoErrors()->assertRedirect('/lecturer/cbt');

        $authored = QuestionVersion::sole();
        $this->assertSame($this->offering->curriculumCourse->course_id, $authored->question->bank->course_id);

        $this->as($this->marker)->put("/lecturer/cbt/questions/{$authored->question_id}", [
            'topic' => 'Lecturer basics',
            'kind' => 'mcq',
            'prompt' => 'Choose the safer answer, revised',
            'options' => "Unsafe\nSafer",
            'accepted' => 'Safer',
        ])->assertSessionHasNoErrors()->assertRedirect('/lecturer/cbt');
        $revised = QuestionVersion::where('prompt', 'Choose the safer answer, revised')->sole();
        $this->assertSame(2, QuestionVersion::where('question_id', $authored->question_id)->count());
        $this->assertSame(2, $revised->revision);

        $item = $this->examItem();
        $this->as($this->marker)->post('/lecturer/cbt/examinations', $this->sitting($item->id, $revised->id))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/lecturer/cbt');

        $this->assertSame(1, Examination::count());
        $this->assertSame(
            'examinations:'.Examination::sole()->id,
            AuditLog::where('action', 'examination.scheduled')->sole()->subject_key,
        );
    }

    public function test_an_officer_lecturer_authors_a_bank_and_schedules_the_sitting_themself(): void
    {
        $officer = $this->officerLecturer();

        $this->as($officer)->post('/lecturer/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Lecturer basics',
            'kind' => 'mcq',
            'prompt' => 'Choose the safer answer',
            'options' => "Unsafe\nSafer",
            'accepted' => 'Safer',
        ])->assertSessionHasNoErrors()->assertRedirect('/lecturer/cbt');

        $bank = QuestionBank::sole();
        $version = QuestionVersion::sole();
        $this->assertSame($this->offering->curriculumCourse->course_id, $bank->course_id);
        $this->assertSame('Lecturer basics', $bank->topic);

        $item = $this->examItem();
        $this->as($officer)->post('/lecturer/cbt/examinations', $this->sitting($item->id, $version->id))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/lecturer/cbt');
        $this->assertSame(
            'examinations:'.Examination::sole()->id,
            AuditLog::where('action', 'examination.scheduled')->sole()->subject_key,
        );

        $this->as($officer)->post('/lecturer/cbt/examinations', $this->sitting($item->id, $version->id))
            ->assertSessionHasErrors('item');
        $this->assertSame(1, Examination::count());
    }

    public function test_a_write_named_on_a_course_outside_the_taught_offerings_is_refused(): void
    {
        $officer = $this->officerLecturer();
        $this->authorQuestion();
        $item = $this->examItem();
        $outside = $this->outsideTheDesk();

        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $outside->bank->course_id,
            'topic' => 'Elsewhere',
            'kind' => 'essay',
            'prompt' => 'Discuss the outside text.',
        ])->assertSessionHasNoErrors();
        $foreign = QuestionVersion::where('prompt', 'Discuss the outside text.')->sole();

        $this->as($officer)->post('/lecturer/cbt/questions', [
            'course' => $outside->bank->course_id,
            'topic' => 'Elsewhere',
            'kind' => 'mcq',
            'prompt' => 'Authored across the border',
        ])->assertNotFound();
        $this->as($officer)->put("/lecturer/cbt/questions/{$foreign->question_id}", [
            'topic' => 'Elsewhere',
            'kind' => 'essay',
            'prompt' => 'Rewritten across the border',
        ])->assertNotFound();
        $draft = AssessmentItem::forceCreate([
            'gradebook_id' => $outside->item->gradebook_id,
            'title' => 'Elsewhere draft',
            'kind' => ItemKind::Exam,
            'weight_percent' => '100',
            'maximum_score' => '10',
        ]);
        $this->as($officer)->post('/lecturer/cbt/examinations', $this->sitting($draft->id, $foreign->id))
            ->assertNotFound();
        $this->as($this->officer)->post('/lecturer/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Basics',
            'kind' => 'essay',
            'prompt' => 'Not a lecturer at all',
        ])->assertForbidden();

        $this->assertSame(2, QuestionVersion::count());
        $this->assertFalse(Examination::where('item_id', $item->id)->exists());
    }

    public function test_an_officer_lecturer_revises_a_banked_question_and_the_paper_follows(): void
    {
        $version = $this->authorQuestion();
        $officer = $this->officerLecturer();

        $this->as($officer)->put("/lecturer/cbt/questions/{$version->question_id}", [
            'topic' => 'Basics',
            'kind' => 'mcq',
            'prompt' => 'Choose the safer answer',
            'options' => "Unsafe\nSafer",
            'accepted' => 'Safer',
        ])->assertSessionHasNoErrors()->assertRedirect('/lecturer/cbt');

        $this->assertSame(2, QuestionVersion::where('question_id', $version->question_id)->count());
        $this->assertSame('Original prompt', $version->fresh()->prompt);
        $this->as($officer)->getJson("/lecturer/cbt/banks/{$version->question->bank_id}")
            ->assertOk()
            ->assertJsonPath('questions.0.revision', 2)
            ->assertJsonPath('questions.0.values.prompt', 'Choose the safer answer');
    }
}
