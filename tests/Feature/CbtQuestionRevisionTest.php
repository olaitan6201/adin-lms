<?php

namespace Tests\Feature;

use App\Models\AssessmentItem;
use App\Models\AttemptQuestion;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

/**
 * A revision rewrites the text and nothing else: it cannot move the question to another bank, rename the
 * bank it sits in, or pull a paper that is already running onto the newer wording.
 */
class CbtQuestionRevisionTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_an_officer_revision_cannot_move_the_question_or_rename_its_bank(): void
    {
        $version = $this->authorQuestion();
        $bank = $version->question->bank;
        $outside = $this->outsideTheDesk();

        $this->as($this->officer)->put("/admin/cbt/questions/{$version->question_id}", [
            'topic' => 'A name the bank never takes',
            'bank' => $outside->bank->id,
            'kind' => 'mcq',
            'prompt' => 'Second prompt',
            'options' => ['Unsafe', 'Safe'],
            'accepted' => 'Safe',
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/cbt');

        $this->assertSame('Basics', $bank->fresh()->topic);
        $this->assertSame('Elsewhere', $outside->bank->fresh()->topic);
        $this->assertSame($bank->id, $version->question->fresh()->bank_id);
        $this->assertSame(2, QuestionBank::count());
        $this->assertSame(1, Question::count());
        $this->assertSame(
            ['Original prompt', 'Second prompt'],
            QuestionVersion::where('question_id', $version->question_id)->orderBy('revision')->pluck('prompt')->all(),
        );
    }

    public function test_the_lecturer_revision_drops_a_bank_key_it_was_never_asked_to_validate(): void
    {
        $version = $this->authorQuestion();

        $this->as($this->marker)->put("/lecturer/cbt/questions/{$version->question_id}", [
            'topic' => 'Renamed by the payload',
            'bank' => 'not-a-bank',
            'kind' => 'mcq',
            'prompt' => 'Rewritten by the lecturer',
            'options' => ['Unsafe', 'Safe'],
            'accepted' => 'Safe',
        ])->assertSessionHasNoErrors()->assertRedirect('/lecturer/cbt');

        $this->assertSame($version->question->bank_id, $version->question->fresh()->bank_id);
        $this->assertSame('Basics', $version->question->bank->fresh()->topic);
        $this->assertSame(1, QuestionBank::count());
        $this->assertSame([1, 2], $this->revisionsOf($version->question_id));
    }

    public function test_a_revision_leaves_the_topic_it_came_to_edit_alone(): void
    {
        $version = $this->authorQuestion();
        $question = $version->question;

        $this->as($this->marker)->put("/lecturer/cbt/questions/{$question->id}", [
            'topic' => 'Renamed on the way out',
            'kind' => 'mcq',
            'prompt' => 'Edited on the desk',
            'options' => ['Unsafe', 'Safe'],
            'accepted' => 'Safe',
        ])->assertSessionHasNoErrors()->assertRedirect('/lecturer/cbt');

        $this->assertSame('Basics', $question->bank->fresh()->topic);
        $this->assertSame(1, QuestionBank::count());
        $this->assertSame('Edited on the desk', $this->latestVersion($question->id)->prompt);
    }

    /**
     * The sitting draws from this bank, so the bank is closed to authoring from then on. What the freeze
     * protects is the paper each candidate already holds: the attempt keeps the wording written on its own
     * record even when the bank carries a newer revision.
     */
    public function test_a_running_attempt_keeps_the_wording_it_started_on_and_its_bank_stays_closed(): void
    {
        $this->setupItems(['exam']);
        $first = $this->authorQuestion();
        $this->revise($first->question_id, 'Second prompt');
        $drawn = $this->latestVersion($first->question_id);
        $this->scheduleThroughLecturer(AssessmentItem::sole());
        $this->as($this->member->student->user)
            ->post('/examinations/'.Examination::sole()->id.'/start')
            ->assertRedirect();
        $attempt = ExaminationAttempt::sole();
        $question = AttemptQuestion::where('attempt_id', $attempt->id)->sole();
        $this->assertSame($drawn->id, $question->version_id);

        $this->as($this->officer)->put("/admin/cbt/questions/{$first->question_id}", [
            'kind' => 'mcq',
            'prompt' => 'Third prompt',
            'options' => ['Unsafe', 'Safe'],
            'accepted' => 'Safe',
        ])->assertSessionHasErrors('topic');

        $this->assertSame([1, 2], $this->revisionsOf($first->question_id));
        $this->assertSame('Original prompt', $first->fresh()->prompt);
        $this->fileRevision($drawn, 'Third prompt the door refused');
        $this->assertSame($drawn->id, $question->fresh()->version_id);
        $this->as($this->member->student->user)->get("/attempts/{$attempt->id}")->assertInertia(
            fn (Page $page) => $page->where('questions.0.prompt', 'Second prompt'),
        );
    }

    /**
     * A revision reaching the bank without the authoring door, which is how a restored package writes one.
     * The sitting must not follow it.
     */
    private function fileRevision(QuestionVersion $base, string $prompt): void
    {
        QuestionVersion::forceCreate([
            'question_id' => $base->question_id,
            'revision' => 1 + (int) QuestionVersion::where('question_id', $base->question_id)->max('revision'),
            'kind' => $base->kind,
            'prompt' => $prompt,
            'options' => $base->options,
            'marking_key' => $base->marking_key,
        ]);
    }

    private function revise(string $questionId, string $prompt): void
    {
        $this->as($this->officer)->put("/admin/cbt/questions/{$questionId}", [
            'kind' => 'mcq',
            'prompt' => $prompt,
            'options' => ['Unsafe', 'Safe'],
            'accepted' => 'Safe',
        ])->assertSessionHasNoErrors();
    }

    private function latestVersion(string $questionId): QuestionVersion
    {
        return QuestionVersion::where('question_id', $questionId)->latest('id')->firstOrFail();
    }

    /** @return list<int> */
    private function revisionsOf(string $questionId): array
    {
        return QuestionVersion::where('question_id', $questionId)
            ->orderBy('revision')
            ->pluck('revision')
            ->map(fn ($revision): int => (int) $revision)
            ->all();
    }
}
