<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\QuestionKind;
use App\Enums\Assessment\RoundingRule;
use App\Models\AttemptQuestion;
use App\Models\ExaminationAttempt;
use App\Models\ExaminationResponse;
use App\Models\ExamSlot;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * Draws a sitting's paper and marks it.
 *
 * The blueprint is the bank list the sitting was scheduled against, so opening an attempt picks a fresh
 * question from each bank, at its newest revision, and keeps the paper by writing the picked revision id
 * onto `attempt_questions.version_id`. That record is what a result is reproduced against: a later read
 * renders the stored paper instead of drawing again, and a bank edited afterwards cannot reach a sitting
 * that already answered from it.
 */
class ExamPaper
{
    public function __construct(
        private MatchingCredit $matching,
        private GapFillCredit $gaps,
    ) {}

    public function generate(ExaminationAttempt $attempt): void
    {
        $exam = $attempt->exam;
        $slots = ExamSlot::with('drawFromBank')->where('exam_id', $exam->id)->orderBy('position')->get();
        abort_if($slots->isEmpty(), 422, 'No paper available.');
        $paper = $this->draw($slots, (string) $exam->item->courseId());
        if ($exam->shuffle_questions) {
            shuffle($paper);
        }

        foreach ($paper as $index => $question) {
            AttemptQuestion::forceCreate([
                'attempt_id' => $attempt->id,
                'position' => $index + 1,
                'version_id' => $question['version']->id,
                'possible_points' => $question['points'],
                'option_order' => $this->optionOrder($question['version'], $exam->shuffle_options),
            ]);
        }
    }

    public function mark(ExaminationAttempt $attempt): ?string
    {
        $total = BigDecimal::zero();
        $manual = false;
        $rule = $attempt->exam->item->gradebook->policy->rounding_rule;
        abort_if($rule === RoundingRule::None, 422, 'A rounding policy is required for examination scores.');
        foreach (AttemptQuestion::with('version')->where('attempt_id', $attempt->id)->get() as $q) {
            if (! $q->version->kind->isObjective()) {
                $manual = true;

                continue;
            }

            $answer = ExaminationResponse::where('attempt_question_id', $q->id)
                ->latest('revision')
                ->first()?->answer['value'] ?? null;
            $points = $q->version->kind === QuestionKind::GapFill
                ? $this->gaps->award($q, $answer, $rule->mode())
                : $this->matching->award($q, $answer, $rule->mode());
            $q->forceFill(['awarded_points' => $points])->save();
            $total = $total->plus($points);
        }

        return $manual ? null : (string) $total;
    }

    /**
     * One unrepeated newest revision per slot, with the marks the blueprint carries for that slot.
     *
     * @param  Collection<int, ExamSlot>  $slots
     * @return list<array{version: QuestionVersion, points: string}>
     */
    private function draw(Collection $slots, string $course): array
    {
        $used = [];
        $paper = [];
        foreach ($slots as $slot) {
            $version = $this->newestOf($slot, $course, $used);
            abort_unless($version !== null, 422, 'Question pool exhausted.');
            $used[] = $version->question_id;
            $paper[] = ['version' => $version, 'points' => (string) $slot->points];
        }

        return $paper;
    }

    /**
     * @param  list<string>  $used  Questions this paper already carries, so one question is never asked twice.
     */
    private function newestOf(ExamSlot $slot, string $course, array $used): ?QuestionVersion
    {
        $bank = QuestionBank::where('course_id', $course)->find((string) $slot->draw_from_bank_id);
        if ($bank === null) {
            return null;
        }

        return QuestionVersion::whereHas('question', fn ($query) => $query->where('bank_id', $bank->id)->whereNotIn('question_id', $used))
            ->where('revision', fn ($query) => $query->from('question_versions as v')
                ->selectRaw('max(v.revision)')
                ->whereColumn('v.question_id', 'question_versions.question_id'))
            ->inRandomOrder()
            ->first();
    }

    /**
     * The order the candidate reads the question in.
     *
     * A matching paper puts the answers in its right column, so that column is never left in stored
     * order: the sitting would hand out the pairs. Shuffling alone is not enough on a small question — a
     * two-pair paper lands in the answer order half the time — so an order that reads straight down the
     * pairs is turned along once. The lecturer's choices cover the choices of a normal question
     * (`shuffle_options`) and the order of the questions themselves (`shuffle_questions`).
     */
    private function optionOrder(QuestionVersion $version, bool $shuffleChoices): array
    {
        if ($version->kind !== QuestionKind::Matching) {
            $options = $version->options ?? [];
            if ($shuffleChoices) {
                shuffle($options);
            }

            return $options;
        }

        $matching = $version->marking_key['matching'];
        $left = array_column($matching['left'], 'id');
        $right = array_column($matching['right'], 'id');
        shuffle($right);
        if ($this->readsStraightDownThePairs($left, $right, $matching['pairs'])) {
            $right[] = array_shift($right);
        }

        return compact('left', 'right');
    }

    /**
     * Whether every served answer sits under the term it answers.
     *
     * @param  list<string>  $left
     * @param  list<string>  $right
     * @param  array<string, string>  $pairs
     */
    private function readsStraightDownThePairs(array $left, array $right, array $pairs): bool
    {
        foreach ($left as $index => $leftId) {
            if (($pairs[$leftId] ?? null) !== ($right[$index] ?? null)) {
                return false;
            }
        }

        return true;
    }
}
