<?php

namespace Tests\Feature\Assessment;

use App\Enums\QuestionBankAccess;
use App\Models\QuestionBank;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\BuildsCbtDesk;

/**
 * Reading the offering's question page when the bank behind a question was marked officers-only: the rows
 * come off the list and the direct addresses refuse, because a preview is where the accepted answers are.
 * A bank left open stays readable by every lecturer on the course, so the rule closes the restricted bank
 * without locking the offering out of its own material.
 */
class RestrictedBankReadTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_an_open_bank_reads_the_same_for_every_lecturer_on_the_course(): void
    {
        $version = $this->authorQuestion();
        $lecturer = $this->plainLecturer();
        $list = "/courses/{$this->offering->id}/question-banks";
        $question = "/courses/{$this->offering->id}/questions/{$version->question_id}";

        $this->as($lecturer)->get($list)
            ->assertInertia(fn (Page $page) => $page
                ->where('questions.0.topic', 'Basics')
                ->where('questions.0.frozen', false));
        $this->as($lecturer)->get($question)
            ->assertInertia(fn (Page $page) => $page
                ->where('question.topic', 'Basics')
                ->where('question.frozen', false)
                ->where('question.marking_key.accepted', ['Safe']));
        $this->as($lecturer)->get("$question/edit")
            ->assertInertia(fn (Page $page) => $page->where('frozen', false));
    }

    public function test_a_restricted_bank_reads_only_for_an_examination_officer(): void
    {
        $version = $this->authorQuestion();
        $lecturer = $this->plainLecturer();
        $list = "/courses/{$this->offering->id}/question-banks";
        $question = "/courses/{$this->offering->id}/questions/{$version->question_id}";
        $bank = QuestionBank::query()->findOrFail($version->question->bank_id);
        $bank->forceFill(['access' => QuestionBankAccess::Restricted])->save();

        $this->as($lecturer)->get($list)->assertInertia(fn (Page $page) => $page->has('questions', 0));
        $this->as($lecturer)->get($question)->assertForbidden();
        $this->as($lecturer)->get("$question/edit")->assertForbidden();
        $this->as($this->marker)->get($question)->assertForbidden();

        $reader = $this->officerLecturer();
        $this->as($reader)->get($list)->assertInertia(fn (Page $page) => $page->has('questions', 1));
        $this->as($reader)->get($question)
            ->assertInertia(fn (Page $page) => $page->where('question.marking_key.accepted', ['Safe']));
    }
}
