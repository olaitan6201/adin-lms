<?php

namespace Tests\Support;

use App\Models\AssessmentItem;
use App\Models\Enrolment;
use App\Models\Examination;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;

/**
 * One question of every prompt kind the CBT desk offers, each filed in its own bank, and the sitting that asks
 * all eight at five marks apiece.
 *
 * A kind earns its coverage by being authored, scheduled, served, answered and marked: an enum walk only proves
 * the desk accepts the word. So each topic here carries the payload a lecturer would post for that kind, and
 * because each question stands alone in its own bank, the bank list is the paper list. A kind that never reaches
 * a candidate then shows up as a missing topic rather than as a row nobody looked at.
 *
 * The four objective kinds carry an answer the tests can write out; the four a person grades by hand carry a
 * marking guide, because that is what a marker reads. Each accepted figure is deliberately distinctive, so a
 * leak into the candidate payload is findable as plain text.
 *
 * Use with {@see SitsPalettePaper}, which seats a candidate at the paper these helpers author, inside a class that
 * extends Tests\Feature\Assessment\AssessmentCase.
 */
trait AuthorsPromptKinds
{
    /**
     * topic => the authoring payload beside course and topic, in the order the paper asks them.
     *
     * @var array<string, array<string, mixed>>
     */
    private const PALETTE = [
        'Choices' => [
            'kind' => 'mcq',
            'prompt' => 'Which of these numbers is prime?',
            'options' => ['9', '2', '4', '6'],
            'accepted' => '2',
        ],
        'Truth' => [
            'kind' => 'true_false',
            'prompt' => 'Zero is an even number.',
            'accepted' => 'True',
        ],
        'Gaps' => [
            'kind' => 'gap_fill',
            'prompt' => 'Water boils at {{a}} and freezes at {{b}}.',
            'gaps' => [['one hundred degrees'], ['zero degrees']],
        ],
        'Pairs' => [
            'kind' => 'matching',
            'prompt' => 'Put each capital under the country it belongs to.',
            'matching' => [
                ['left' => 'Paris', 'right' => 'France'],
                ['left' => 'Berlin', 'right' => 'Germany'],
                ['left' => 'Rome', 'right' => 'Italy'],
            ],
        ],
        'Brief' => [
            'kind' => 'short_answer',
            'prompt' => 'Name the process by which water crosses a cell membrane.',
            'guide' => 'Award the mark for the word osmosis.',
            'keywords' => ['osmosis'],
        ],
        'Prose' => [
            'kind' => 'essay',
            'prompt' => 'Discuss the two main causes of the 1845 famine.',
            'guide' => 'Award one mark for each cause worked through.',
            'keywords' => ['blight'],
        ],
        'Code' => [
            'kind' => 'programming',
            'prompt' => 'Write a loop that sums the numbers from one to n.',
            'guide' => 'Award the mark for a loop that carries a running total.',
        ],
        'Bench' => [
            'kind' => 'practical',
            'prompt' => 'Record the reading the apparatus gave, with its unit.',
            'guide' => 'Award the mark for a reading with a unit beside it.',
        ],
    ];

    /** @return list<string> every topic, in paper order. */
    private function paletteTopics(): array
    {
        return array_keys(self::PALETTE);
    }

    /** The one question the palette filed under `topic`. */
    private function paletteQuestion(string $topic): Question
    {
        return Question::whereHas('bank', fn ($bank) => $bank->where('topic', $topic))->sole();
    }

    /** @return list<string> the palette's question ids, in paper order. */
    private function paletteQuestions(): array
    {
        $ids = [];
        foreach ($this->paletteTopics() as $topic) {
            $ids[] = (string) $this->paletteQuestion($topic)->id;
        }

        return $ids;
    }

    /** @return list<string> the palette's bank ids, in the same order. */
    private function paletteBanks(): array
    {
        $ids = [];
        foreach ($this->paletteTopics() as $topic) {
            $ids[] = (string) QuestionBank::where('topic', $topic)->sole()->id;
        }

        return $ids;
    }

    /** The newest version of the palette question filed under `topic`. */
    private function paletteVersion(string $topic): QuestionVersion
    {
        return QuestionVersion::where('question_id', $this->paletteQuestion($topic)->id)
            ->latest('revision')
            ->sole();
    }

    /** Author the palette: eight questions, one of each kind, each alone in its own bank. */
    private function authorThePalette(): void
    {
        foreach (self::PALETTE as $topic => $question) {
            $this->as($this->marker)->post('/lecturer/cbt/questions', [
                'course' => $this->offering->curriculumCourse->course_id,
                'topic' => $topic,
            ] + $question)->assertSessionHasNoErrors();
        }

        $this->assertSame(8, Question::count());
        $this->assertSame(8, QuestionBank::count());
    }

    /**
     * Schedule a sitting that asks the whole palette at five marks a question, reaching the item's forty.
     *
     * @param  array{choices?: bool, questions?: bool}  $shifts  The desk's two shuffle switches, both on unless a test says otherwise.
     */
    private function schedulePalette(AssessmentItem $item, array $shifts = []): Examination
    {
        $paper = [];
        foreach ($this->paletteTopics() as $topic) {
            $paper[] = ['question' => (string) $this->paletteQuestion($topic)->id, 'points' => '5'];
        }

        $this->as($this->marker)->post('/lecturer/cbt/examinations', [
            'item' => (string) $item->id,
            'title' => $item->title,
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
            'duration_seconds' => 600,
            'shuffle_choices' => $shifts['choices'] ?? true,
            'shuffle_questions' => $shifts['questions'] ?? true,
            'banks' => $this->paletteBanks(),
            'obtainable' => '40',
            'paper' => $paper,
        ])->assertSessionHasNoErrors();

        return Examination::where('item_id', $item->id)->sole();
    }

    /**
     * The examination item the palette is worth: an exam record whose maximum covers all eight questions.
     */
    private function paletteItem(): AssessmentItem
    {
        $this->makeBook([['title' => 'Mid-term', 'kind' => 'exam', 'maximum' => '40']]);

        return AssessmentItem::sole();
    }

    /**
     * A candidate who may be handed a seat: a registered enrolment on this offering, which is all the learner
     * door asks for. Several of these are how a drawn paper is shown to be each candidate's own.
     */
    private function paletteCandidate(): Enrolment
    {
        return Enrolment::factory()->create(['offering_id' => $this->offering->id]);
    }
}
