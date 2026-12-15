<?php

namespace Tests\Feature;

use App\Enums\QuestionBankAccess;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\ExamSlot;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;
use Tests\Support\StoredJson;

/**
 * Writing through the lecturer desk: authoring a bank, revising a question and scheduling the sitting,
 * each done without the examination permission the admin desk requires.
 */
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
            'options' => ['Unsafe', 'Safer'],
            'accepted' => 'Safer',
        ])->assertSessionHasNoErrors()->assertRedirect('/lecturer/cbt');

        $authored = QuestionVersion::sole();
        $this->assertSame($this->offering->curriculumCourse->course_id, $authored->question->bank->course_id);

        $this->as($this->marker)->put("/lecturer/cbt/questions/{$authored->question_id}", [
            'topic' => 'Lecturer basics',
            'kind' => 'mcq',
            'prompt' => 'Choose the safer answer, revised',
            'options' => ['Unsafe', 'Safer'],
            'accepted' => 'Safer',
        ])->assertSessionHasNoErrors()->assertRedirect('/lecturer/cbt');
        $revised = QuestionVersion::where('prompt', 'Choose the safer answer, revised')->sole();
        $this->assertSame(2, QuestionVersion::where('question_id', $authored->question_id)->count());
        $this->assertSame(2, $revised->revision);

        $item = $this->examItem();
        $this->as($this->marker)->post('/lecturer/cbt/examinations', $this->bankedSitting($item->id, [$authored->question->bank_id]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/lecturer/cbt');

        $this->assertSame(1, Examination::count());
        $this->assertSame(
            [$authored->question->id],
            ExamSlot::where('exam_id', Examination::sole()->id)->pluck('question_id')->all(),
        );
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
            'options' => ['Unsafe', 'Safer'],
            'accepted' => 'Safer',
        ])->assertSessionHasNoErrors()->assertRedirect('/lecturer/cbt');

        $bank = QuestionBank::sole();
        $this->assertSame($this->offering->curriculumCourse->course_id, $bank->course_id);
        $this->assertSame('Lecturer basics', $bank->topic);
        $this->assertSame($bank->id, QuestionVersion::sole()->question->bank_id);

        $item = $this->examItem();
        $this->as($officer)->post('/lecturer/cbt/examinations', $this->bankedSitting($item->id, [$bank->id]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/lecturer/cbt');
        $this->assertSame(
            'examinations:'.Examination::sole()->id,
            AuditLog::where('action', 'examination.scheduled')->sole()->subject_key,
        );

        $this->as($officer)->post('/lecturer/cbt/examinations', $this->bankedSitting($item->id, [$bank->id]))
            ->assertSessionHasErrors('item');
        $this->assertSame(1, Examination::count());
    }

    public function test_an_officer_lecturer_revises_a_banked_question_and_the_paper_follows(): void
    {
        $version = $this->authorQuestion();
        $officer = $this->officerLecturer();

        $this->as($officer)->put("/lecturer/cbt/questions/{$version->question_id}", [
            'topic' => 'Basics',
            'kind' => 'mcq',
            'prompt' => 'Choose the safer answer',
            'options' => ['Unsafe', 'Safer'],
            'accepted' => 'Safer',
        ])->assertSessionHasNoErrors()->assertRedirect('/lecturer/cbt');

        $this->assertSame(2, QuestionVersion::where('question_id', $version->question_id)->count());
        $this->assertSame('Original prompt', $version->fresh()->prompt);
        $this->assertSame('Basics', $version->question->bank->fresh()->topic);
        $this->as($officer)->getJson("/lecturer/cbt/banks/{$version->question->bank_id}")
            ->assertOk()
            ->assertJsonPath('questions.0.revision', 2)
            ->assertJsonPath('questions.0.values.prompt', 'Choose the safer answer');
    }

    /**
     * A payload naming a bank files there without touching the (course, topic) pair; the bank the lecturer
     * has no business with is refused exactly as the bank drawer refuses it.
     */
    public function test_a_named_bank_takes_the_question_and_an_untouchable_bank_does_not(): void
    {
        $officer = $this->officerLecturer();
        $authored = $this->authorQuestion();
        $taught = $authored->question->bank;
        $outside = $this->outsideTheDesk();

        $this->as($officer)->post('/lecturer/cbt/questions', [
            'bank' => $taught->id,
            'kind' => 'true_false',
            'prompt' => 'A named bank keeps its topic.',
            'accepted' => 'True',
        ])->assertSessionHasNoErrors()->assertRedirect('/lecturer/cbt');

        $added = QuestionVersion::latest('id')->firstOrFail();
        $this->assertSame($taught->id, $added->question->bank_id);
        $this->assertSame(['True', 'False'], $added->options);
        $this->assertSame(
            StoredJson::ordered(['accepted' => ['True'], 'guide' => '', 'keywords' => []]),
            StoredJson::ordered($added->marking_key),
        );

        $this->as($officer)->post('/lecturer/cbt/questions', [
            'bank' => $outside->bank->id,
            'kind' => 'mcq',
            'prompt' => 'Into a bank on a course I do not teach',
            'options' => ['One', 'Two'],
            'accepted' => 'One',
        ])->assertNotFound();

        $restricted = QuestionBank::forceCreate([
            'course_id' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Officers only',
            'access' => QuestionBankAccess::Restricted,
        ]);
        $this->as($this->plainLecturer())->post('/lecturer/cbt/questions', [
            'bank' => $restricted->id,
            'kind' => 'mcq',
            'prompt' => 'Into a restricted bank without the permission',
            'options' => ['One', 'Two'],
            'accepted' => 'One',
        ])->assertForbidden();

        $this->assertSame(3, QuestionBank::count());
        $this->assertSame(2, QuestionVersion::count());
    }
}
