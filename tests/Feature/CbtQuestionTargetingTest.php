<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

/**
 * Where a new question is filed: the bank it names, or the (course, topic) pair that opens one. A bank
 * the writer has no business with stays closed, and a topic beside a named bank creates nothing.
 */
class CbtQuestionTargetingTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_a_named_bank_files_the_question_and_neither_course_nor_topic_is_needed(): void
    {
        $this->author(['topic' => 'Cell biology', 'kind' => 'essay', 'prompt' => 'Describe the organelle.'])
            ->assertSessionHasNoErrors();
        $bank = QuestionBank::sole();

        $this->author(['bank' => $bank->id, 'kind' => 'short_answer', 'prompt' => 'Name the process.'])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/cbt');
        $filed = QuestionVersion::latest('id')->firstOrFail();
        $this->assertSame($bank->id, $filed->question->bank_id);

        $this->author([
            'bank' => $bank->id,
            'topic' => 'A topic that must not open a bank',
            'kind' => 'essay',
            'prompt' => 'Discuss the same bank.',
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, QuestionBank::count());
        $this->assertSame('Cell biology', $bank->fresh()->topic);
        $this->assertSame($bank->id, QuestionVersion::latest('id')->firstOrFail()->question->bank_id);
        $this->assertSame(3, Question::count());
    }

    public function test_a_course_and_a_topic_open_the_bank_they_name_and_the_topic_reuses_it(): void
    {
        $this->author(['topic' => 'Photosynthesis', 'kind' => 'essay', 'prompt' => 'Explain the light stage.'])
            ->assertSessionHasNoErrors();
        $this->author(['topic' => 'Photosynthesis', 'kind' => 'essay', 'prompt' => 'Explain the dark stage.'])
            ->assertSessionHasNoErrors();

        $bank = QuestionBank::sole();
        $this->assertSame('Photosynthesis', $bank->topic);
        $this->assertSame($this->taughtCourse(), $bank->course_id);
        $this->assertSame(2, Question::where('bank_id', $bank->id)->count());
    }

    public function test_a_payload_naming_neither_a_bank_nor_a_course_and_topic_is_refused(): void
    {
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'kind' => 'essay',
            'prompt' => 'No target at all.',
        ])->assertSessionHasErrors(['course', 'topic']);

        $this->assertSame(0, Question::count());
        $this->assertSame(0, QuestionBank::count());
    }

    public function test_a_bank_that_is_not_a_known_bank_cannot_be_named(): void
    {
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'bank' => Str::uuid()->toString(),
            'kind' => 'essay',
            'prompt' => 'Into a bank that does not exist.',
        ])->assertSessionHasErrors('bank');

        $this->as($this->officer)->post('/admin/cbt/questions', [
            'bank' => 'not-a-uuid',
            'kind' => 'essay',
            'prompt' => 'Into a bank with a malformed key.',
        ])->assertSessionHasErrors('bank');

        $this->assertSame(0, Question::count());
    }

    public function test_the_offering_bank_page_needs_no_course_key_and_files_on_that_offering(): void
    {
        $this->as($this->marker)->post("/courses/{$this->offering->id}/question-banks", [
            'topic' => 'From the bank page',
            'kind' => 'mcq',
            'prompt' => 'Pick the safer answer',
            'options' => ['Unsafe', 'Safer'],
            'accepted' => 'Safer',
        ])->assertSessionHasNoErrors()
            ->assertRedirect("/courses/{$this->offering->id}/questions/".Question::sole()->id);

        $bank = QuestionBank::sole();
        $this->assertSame('From the bank page', $bank->topic);
        $this->assertSame($this->taughtCourse(), $bank->course_id);

        $this->as($this->marker)->post("/courses/{$this->offering->id}/question-banks", [
            'bank' => $bank->id,
            'kind' => 'essay',
            'prompt' => 'Back into the page own bank.',
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, Question::where('bank_id', $bank->id)->count());
    }

    public function test_the_offering_bank_page_refuses_a_bank_from_another_course(): void
    {
        $outside = $this->outsideTheDesk();

        $this->as($this->marker)->post("/courses/{$this->offering->id}/question-banks", [
            'bank' => $outside->bank->id,
            'kind' => 'essay',
            'prompt' => 'Filed across the course border.',
        ])->assertNotFound();

        $this->assertSame(1, QuestionBank::count());
        $this->assertSame(0, Question::count());
    }

    /** @param array<string, mixed> $fields */
    private function author(array $fields): TestResponse
    {
        return $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->taughtCourse(),
        ] + $fields);
    }

    private function taughtCourse(): string
    {
        return (string) $this->offering->curriculumCourse->course_id;
    }
}
