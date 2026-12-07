<?php

namespace Tests\Feature;

use App\Enums\Assessment\ItemKind;
use App\Enums\QuestionBankAccess;
use App\Models\AssessmentItem;
use App\Models\Examination;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

/**
 * Who the lecturer desk lets write where: the offerings a lecturer was not allocated to, and the banks
 * their author marked officers-only. Both refuse by the reader's scope, not by the shape of the payload.
 */
class LecturerCbtScopeTest extends AssessmentCase
{
    use BuildsCbtDesk;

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
        $this->as($officer)->post('/lecturer/cbt/examinations', $this->bankedSitting($draft->id, [$foreign->question->bank_id]))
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

    /**
     * A new-bank payload is filed by (course, topic), so a topic a restricted bank already carries belongs
     * to that bank. It is authorised as the bank it is, not as a bank being made, and the officer who may
     * write there still can.
     */
    public function test_a_topic_carrying_a_restricted_bank_is_refused_as_that_bank(): void
    {
        $course = $this->offering->curriculumCourse->course_id;
        $restricted = QuestionBank::forceCreate([
            'course_id' => $course,
            'topic' => 'Officers only',
            'access' => QuestionBankAccess::Restricted,
        ]);

        $this->as($this->plainLecturer())->post('/lecturer/cbt/questions', [
            'course' => $course,
            'topic' => 'Officers only',
            'kind' => 'mcq',
            'prompt' => 'Filed into a restricted bank by its topic',
            'options' => ['One', 'Two'],
            'accepted' => 'One',
        ])->assertForbidden();

        $this->assertSame(0, Question::count());

        $this->as($this->officerLecturer())->post('/lecturer/cbt/questions', [
            'course' => $course,
            'topic' => 'Officers only',
            'kind' => 'mcq',
            'prompt' => 'Filed into a restricted bank by an officer',
            'options' => ['One', 'Two'],
            'accepted' => 'One',
        ])->assertSessionHasNoErrors()->assertRedirect('/lecturer/cbt');

        $filed = QuestionVersion::sole();
        $this->assertSame($restricted->id, $filed->question->bank_id);
        $this->assertSame(1, QuestionBank::count());
        $this->assertSame(['One', 'Two'], $filed->options);
    }
}
