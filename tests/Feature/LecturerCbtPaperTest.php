<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Models\Question;
use App\Models\QuestionBank;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

/**
 * The bounds of the paper the lecturer builds: the banks are the palette, and the questions named on the
 * paper have to come out of that palette. A bank of another course is another lecturer's paper, an empty
 * bank has nothing to ask, and a question left out of the banks named was not picked from them.
 */
class LecturerCbtPaperTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_the_palette_names_course_banks_that_hold_questions(): void
    {
        $version = $this->authorQuestion();
        $item = $this->examItem();
        $outside = $this->outsideTheDesk();
        $barren = QuestionBank::forceCreate([
            'course_id' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Written next term',
        ]);

        $this->as($this->marker)->postJson('/lecturer/cbt/examinations', [
            'paper' => [['question' => $version->question_id, 'points' => '10']],
        ] + $this->bankedSitting($item->id, [$outside->bank->id]))->assertStatus(422)->assertJsonValidationErrors([
            'banks' => 'Choose question banks that belong to the course of this item.',
        ]);
        $this->as($this->marker)->postJson('/lecturer/cbt/examinations', $this->bankedSitting($item->id, [$barren->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'paper' => 'Choose the questions this sitting asks and the marks each carries.',
            ]);

        $this->assertSame(0, Examination::where('item_id', $item->id)->count());
    }

    public function test_a_question_the_named_banks_do_not_hold_is_not_this_papers_to_carry(): void
    {
        $version = $this->authorQuestion();
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Advanced',
            'kind' => 'mcq',
            'prompt' => 'Asked from the second shelf',
            'options' => ['Unsafe', 'Safe'],
            'accepted' => 'Safe',
        ])->assertSessionHasNoErrors();
        $elsewhere = Question::where('bank_id', '!=', $version->question->bank_id)->sole();
        $item = $this->examItem();

        $this->as($this->marker)->postJson('/lecturer/cbt/examinations', [
            'paper' => [['question' => $elsewhere->id, 'points' => '10']],
        ] + $this->bankedSitting($item->id, [$version->question->bank_id]))->assertStatus(422)->assertJsonValidationErrors([
            'paper' => 'Choose the questions from the banks you picked for this course.',
        ]);

        $this->assertSame(0, Examination::count());
    }
}
