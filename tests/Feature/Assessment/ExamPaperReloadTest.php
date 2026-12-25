<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\QuestionKind;
use App\Models\AttemptQuestion;
use App\Models\ExaminationAttempt;
use App\Models\ExamSlot;
use App\Models\QuestionVersion;
use Tests\Support\AuthorsPromptKinds;
use Tests\Support\SitsPalettePaper;

/**
 * A paper is dealt once, kept, and read the same way every time its candidate reloads it.
 *
 * Both halves of that matter. A candidate who refreshes must not find their questions re-dealt, because the
 * answers they had already placed would move out from under them; and two candidates at the same shuffled
 * sitting must not be handed the same paper, which is the whole point of the switch. With the switches off the
 * paper is the author's own order, untouched, so it is the switches doing the dealing rather than the desk
 * dealing however it likes.
 */
class ExamPaperReloadTest extends AssessmentCase
{
    use AuthorsPromptKinds;
    use SitsPalettePaper;

    public function test_a_reloaded_attempt_reads_the_paper_it_was_first_handed(): void
    {
        $this->authorThePalette();
        $exam = $this->schedulePalette($this->paletteItem());
        $learner = $this->member;
        $student = $learner->student->user;
        $attempt = $this->seatAt($learner, $exam);

        $held = $this->heldPaper($attempt);
        $first = $this->servedPaper($student, $attempt);
        $this->assertSame($held, $this->servedLines($first), 'The paper on screen is not the paper the attempt holds.');

        for ($reload = 0; $reload < 3; $reload++) {
            $again = $this->servedPaper($student, $attempt);
            $this->assertSame($first, $again, 'A reload re-dealt this candidate’s paper.');
            $this->assertSame($held, $this->servedLines($again), 'A reload moved the paper on screen.');
        }

        $this->assertSame($held, $this->heldPaper($attempt->fresh()), 'A reload rewrote the stored paper.');
        $this->assertSame(1, ExaminationAttempt::count());
    }

    public function test_the_matching_column_is_never_left_reading_straight_down_the_pairs(): void
    {
        $this->authorThePalette();
        $exam = $this->schedulePalette($this->paletteItem(), ['choices' => false, 'questions' => false]);
        $learner = $this->member;
        $served = collect($this->servedPaper($learner->student->user, $this->seatAt($learner, $exam)))
            ->firstWhere('kind', 'matching');
        $pairs = $this->paletteVersion('Pairs')->marking_key['matching']['pairs'];

        $terms = array_column($served['matching']['left'], 'id');
        $answers = array_column($served['matching']['right'], 'id');
        $aligned = [];
        foreach ($terms as $index => $term) {
            $aligned[$term] = $answers[$index] ?? null;
        }
        ksort($pairs);
        ksort($aligned);

        $this->assertNotSame($pairs, $aligned, 'The paper put every answer under the term it answers.');
        $this->assertEqualsCanonicalizing(array_keys($pairs), $terms);
        $this->assertEqualsCanonicalizing(array_values($pairs), $answers);
    }

    public function test_an_unshuffled_paper_is_served_in_the_order_the_author_wrote_it(): void
    {
        $this->authorThePalette();
        $exam = $this->schedulePalette($this->paletteItem(), ['choices' => false, 'questions' => false]);
        $learner = $this->member;
        $attempt = $this->seatAt($learner, $exam);
        $served = $this->servedPaper($learner->student->user, $attempt);

        $slots = ExamSlot::where('exam_id', $exam->id)->orderBy('position')->get();
        $this->assertSame($this->paletteQuestions(), $slots->pluck('question_id')->map(strval(...))->all());
        $this->assertSame($this->newestRevisions(), $slots->pluck('question_id')->map($this->versionOf(...))->all());
        $this->assertSame(
            $slots->pluck('question_id')->map($this->versionOf(...))->all(),
            AttemptQuestion::where('attempt_id', $attempt->id)->orderBy('position')->pluck('version_id')->all(),
            'A sitting with both switches off still moved the questions.');

        $byKind = collect($served)->keyBy('kind');
        $this->assertSame(['9', '2', '4', '6'], $byKind['mcq']['options']);
        $this->assertSame(['True', 'False'], $byKind['true_false']['options']);
    }

    public function test_each_candidate_of_a_shuffled_sitting_is_handed_their_own_paper(): void
    {
        $this->authorThePalette();
        $exam = $this->schedulePalette($this->paletteItem());
        $key = (string) $this->paletteVersion('Choices')->id;
        $papers = [];
        $choices = [];

        for ($seat = 0; $seat < 8; $seat++) {
            $learner = $seat === 0 ? $this->member : $this->paletteCandidate();
            $attempt = $this->seatAt($learner, $exam);
            $held = $this->heldPaper($attempt);
            $this->assertSame(
                $held,
                $this->servedLines($this->servedPaper($learner->student->user, $attempt)),
                'Candidate '.($seat + 1).' was shown a paper their attempt does not hold.',
            );

            $papers[] = implode('|', $held);
            $choices[] = $this->lineFor($held, $key);
        }

        $this->assertSame(8, ExaminationAttempt::count());
        $this->assertGreaterThan(1, count(array_unique($papers)), 'Every candidate was dealt the same paper.');
        $this->assertGreaterThan(1, count(array_unique($choices)), 'Every candidate was dealt the same choices.');
    }

    /**
     * The paper an attempt holds: one line per question, in reading order, naming its revision and the ids it
     * is served in. A matching question is read by its right column, which is the half the desk deals.
     *
     * @return list<string>
     */
    private function heldPaper(ExaminationAttempt $attempt): array
    {
        $lines = [];
        $questions = AttemptQuestion::with('version')->where('attempt_id', $attempt->id)->orderBy('position')->get();
        foreach ($questions as $question) {
            $order = (array) $question->option_order;
            $ids = $question->version->kind === QuestionKind::Matching
                ? (array) ($order['right'] ?? [])
                : array_values($order);
            $lines[] = $question->version_id.':'.implode(',', $ids);
        }

        return $lines;
    }

    /**
     * The same lines read off the props a candidate's page was handed, so a reload can be compared with the
     * stored paper rather than with another read of the same props.
     *
     * @param  list<array<string, mixed>>  $paper
     * @return list<string>
     */
    private function servedLines(array $paper): array
    {
        $held = AttemptQuestion::whereIn('id', array_column($paper, 'id'))->get()->keyBy('id');
        $lines = [];

        foreach ($paper as $row) {
            $ids = $row['kind'] === 'matching'
                ? array_column($row['matching']['right'], 'id')
                : array_values((array) $row['options']);
            $question = $held[$row['id']] ?? $this->fail("The page served {$row['id']}, which no attempt holds.");
            $lines[] = $question->version_id.':'.implode(',', $ids);
        }

        return $lines;
    }

    /** The one line of a dealt paper that carries a given revision. */
    private function lineFor(array $lines, string $version): string
    {
        foreach ($lines as $line) {
            if (str_starts_with($line, $version.':')) {
                return $line;
            }
        }

        return $this->fail("No candidate was served revision {$version}.");
    }

    /** @return list<string> the newest revision of each palette question, in paper order. */
    private function newestRevisions(): array
    {
        return array_map(fn (string $topic): string => (string) $this->paletteVersion($topic)->id, $this->paletteTopics());
    }

    /** The revision a scheduled question was carried at when the sitting opened. */
    private function versionOf(string $questionId): string
    {
        return (string) QuestionVersion::where('question_id', $questionId)->latest('revision')->sole()->id;
    }
}
