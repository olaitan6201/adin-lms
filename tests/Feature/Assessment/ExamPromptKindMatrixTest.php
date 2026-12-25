<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\AttemptState;
use App\Enums\Assessment\QuestionKind;
use App\Models\AssessmentScore;
use App\Models\AttemptQuestion;
use App\Models\Examination;
use App\Models\ExamSlot;
use Brick\Math\BigDecimal;
use Tests\Support\AuthorsPromptKinds;
use Tests\Support\SitsPalettePaper;

/**
 * The paper is built from every prompt kind the desk offers, and each kind reaches its candidate in the shape
 * that kind needs — with the answer staying behind the door.
 *
 * The sitting is the one the lecturer named: eight questions at five marks apiece, in their order, and a payload
 * that hands the desk a slot list, a random draw, question text or an attempt count is refused in the desk's own
 * words rather than quietly trimmed. The four objective kinds then score themselves on submission; the four a
 * person grades by hand leave the script waiting, and only the marker's awards close it.
 */
class ExamPromptKindMatrixTest extends AssessmentCase
{
    use AuthorsPromptKinds;
    use SitsPalettePaper;

    /** @var list<string> the keys every served question row carries, in the order they are written. */
    private const SERVED = ['id', 'kind', 'prompt', 'options', 'value', 'revision'];

    public function test_the_sitting_carries_the_paper_its_author_named_and_refuses_a_draw(): void
    {
        $this->authorThePalette();
        $item = $this->paletteItem();
        $exam = $this->schedulePalette($item);

        $slots = ExamSlot::where('exam_id', $exam->id)->orderBy('position')->get();
        $this->assertSame($this->paletteQuestions(), $slots->pluck('question_id')->map(strval(...))->all());
        $this->assertSame(range(1, 8), $slots->pluck('position')->all());
        $this->assertSame(
            array_fill(0, 8, 5.0),
            $slots->pluck('points')->map(fn (mixed $points): float => (float) $points)->all(),
        );
        $this->assertTrue($exam->shuffle_options, 'The shuffle-choices switch never reached the sitting.');
        $this->assertTrue($exam->shuffle_questions, 'The shuffle-questions switch never reached the sitting.');
        $this->assertSame(1, (int) $exam->max_attempts);

        $this->as($this->marker)->post('/lecturer/cbt/examinations', [
            'item' => (string) $item->id,
            'title' => 'A sitting that picks its own paper',
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
            'duration_seconds' => 600,
            'banks' => $this->paletteBanks(),
            'obtainable' => '40',
            'paper' => [['question' => $this->paletteQuestions()[0], 'points' => '5']],
            'slots' => [1 => $this->paletteQuestions()[0]],
            'draws' => [['bank' => $this->paletteBanks()[0], 'count' => 2, 'points' => 5]],
            'selections' => [$this->paletteQuestions()[1]],
            'questions' => [['kind' => 'mcq', 'prompt' => 'Authored on the scheduling form']],
            'max_attempts' => 3,
        ])->assertSessionHasErrors([
            'slots' => 'Choose the questions this sitting asks and the marks each carries.',
            'draws' => 'Set the mark of each question you choose.',
            'selections' => 'Choose the questions this sitting asks and the marks each carries.',
            'questions' => 'Author questions in their bank; the sitting carries the ones you choose.',
            'max_attempts' => 'A scheduled sitting is attempted once.',
        ]);
        $this->assertSame(1, Examination::count(), 'A refused scheduling payload still opened a sitting.');
    }

    public function test_every_prompt_kind_reaches_its_candidate_in_the_shape_that_kind_needs(): void
    {
        $this->authorThePalette();
        $exam = $this->schedulePalette($this->paletteItem());
        $learner = $this->member;
        $paper = $this->servedPaper($learner->student->user, $this->seatAt($learner, $exam));
        $byKind = collect($paper)->keyBy('kind');

        $this->assertSame(8, count($paper));
        $this->assertEqualsCanonicalizing(
            array_map(fn (QuestionKind $kind): string => $kind->value, QuestionKind::cases()),
            array_column($paper, 'kind'),
            'A kind the desk offers never reached the candidate.',
        );
        $this->assertSame(array_fill(0, 8, '5'), array_column($paper, 'marks'));

        foreach ($paper as $row) {
            $expected = $row['kind'] === 'matching'
                ? [...self::SERVED, 'matching', 'marks']
                : [...self::SERVED, 'marks'];
            $this->assertSame($expected, array_keys($row), "Kind {$row['kind']} was served extra fields.");
        }

        $this->assertEqualsCanonicalizing(['9', '2', '4', '6'], $byKind['mcq']['options']);
        $this->assertEqualsCanonicalizing(['True', 'False'], $byKind['true_false']['options']);
        $this->assertSame('Zero is an even number.', $byKind['true_false']['prompt']);
        $this->assertSame([], $byKind['gap_fill']['options']);
        $this->assertStringContainsString('{{a}}', $byKind['gap_fill']['prompt']);
        $this->assertStringContainsString('{{b}}', $byKind['gap_fill']['prompt']);
        $this->assertSame(
            ['Paris', 'Berlin', 'Rome'],
            array_column($byKind['matching']['matching']['left'], 'label'),
        );
        $this->assertEqualsCanonicalizing(
            ['France', 'Germany', 'Italy'],
            array_column($byKind['matching']['matching']['right'], 'label'),
        );

        foreach (['short_answer', 'essay', 'programming', 'practical'] as $handMarked) {
            $this->assertSame([], $byKind[$handMarked]['options'], "{$handMarked} was served choices it never had.");
            $this->assertNotSame('', $byKind[$handMarked]['prompt']);
        }
    }

    public function test_the_candidate_payload_carries_no_answer_key_of_any_kind(): void
    {
        $this->authorThePalette();
        $exam = $this->schedulePalette($this->paletteItem());
        $learner = $this->member;
        $paper = $this->servedPaper($learner->student->user, $this->seatAt($learner, $exam));
        $page = json_encode($paper, JSON_THROW_ON_ERROR);

        foreach (self::PALETTE as $topic => $question) {
            foreach ($this->answersOf($question) as $secret) {
                $this->assertStringNotContainsString($secret, $page, "The paper handed out the answer for {$topic}.");
            }
        }

        foreach (['accepted', 'marking_key', 'guide', 'keywords', 'gaps'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $page);
        }

        $this->assertSame(array_fill(0, 8, ''), array_column($paper, 'value'));
    }

    public function test_the_objective_kinds_score_themselves_and_the_hand_marked_ones_wait_for_a_marker(): void
    {
        $this->authorThePalette();
        $exam = $this->schedulePalette($this->paletteItem());
        $learner = $this->member;
        $attempt = $this->seatAt($learner, $exam);
        $desk = "/attempts/{$attempt->id}";

        $this->answerThePaper($attempt);
        $awards = $this->handMarkedAwards($attempt);
        $drawn = AttemptQuestion::with('version')->where('attempt_id', $attempt->id)->get();
        $this->assertSame(AttemptState::AwaitingReview, $attempt->fresh()->state);
        $this->assertSame(0, AssessmentScore::where('attempt_id', $attempt->id)->count());

        $autoMarked = $drawn->filter(fn (AttemptQuestion $q): bool => $q->version->kind->isObjective());
        $this->assertSame(4, $autoMarked->count());
        $this->assertSame(
            [5.0, 5.0, 5.0, 5.0],
            $autoMarked->map(fn (AttemptQuestion $q): float => (float) $q->awarded_points)->sort()->values()->all(),
            'An objective kind did not score the mark its author set.',
        );
        $this->assertTrue(
            $drawn->reject(fn (AttemptQuestion $q): bool => $q->version->kind->isObjective())
                ->every(fn (AttemptQuestion $q): bool => $q->awarded_points === null),
            'The auto-scorer marked a question a person has to read.',
        );

        $this->as($this->marker)->post("$desk/review", [
            'base_revision' => 0,
            'reason' => 'Hand-marked against the guides',
            'awards' => $awards,
        ])->assertSessionHasNoErrors();

        $score = AssessmentScore::where('attempt_id', $attempt->id)->sole();
        $this->assertSame(1, (int) $score->revision);
        $this->assertTrue(BigDecimal::of((string) $score->points)->isEqualTo('28'));
        $this->assertNull($score->released_at, 'The first marking released the result on its own.');
        $this->assertSame(AttemptState::Marked, $attempt->fresh()->state);
    }

    /**
     * The text of one palette entry that only an auto-scorer or a marker may ever read. A choice kind's accepted
     * label is one of the options the candidate is shown, so it belongs to the structural check above instead.
     *
     * @param  array<string, mixed>  $question
     * @return list<string>
     */
    private function answersOf(array $question): array
    {
        $answers = [(string) ($question['guide'] ?? '')];
        $answers = array_merge($answers, array_values((array) ($question['keywords'] ?? [])));

        foreach ((array) ($question['gaps'] ?? []) as $accepted) {
            $answers[] = (string) $accepted[0];
        }

        foreach ((array) ($question['matching'] ?? []) as $pair) {
            $answers[] = $pair['left'].'|'.$pair['right'];
        }

        return array_values(array_filter($answers, fn (string $value): bool => $value !== ''));
    }
}
