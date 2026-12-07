<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\QuestionKind;
use App\Enums\Assessment\RoundingRule;
use App\Models\AttemptQuestion;
use App\Models\ExaminationAttempt;
use App\Models\ExaminationResponse;
use App\Models\ExamSlot;
use App\Models\QuestionVersion;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * Builds a sitting's paper from the questions its author filed and marks it.
 *
 * The blueprint is the question list the lecturer scheduled, so opening an attempt takes each question at
 * its newest revision and keeps the paper by writing the picked revision id onto
 * `attempt_questions.version_id`. That record is what a result is reproduced against: a later read renders
 * the stored paper instead of taking a revision again, and a question revised afterwards cannot reach a
 * sitting that already met it.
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
        $slots = ExamSlot::where('exam_id', $exam->id)->orderBy('position')->get();
        abort_if($slots->isEmpty(), 422, 'No paper available.');
        $paper = $this->named($slots);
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
     * The newest revision of each question the paper carries, with the marks its author set for it.
     *
     * @param  Collection<int, ExamSlot>  $slots
     * @return list<array{version: QuestionVersion, points: string}>
     */
    private function named(Collection $slots): array
    {
        $versions = $this->newestRevisions($slots->pluck('question_id')->map(fn ($id): string => (string) $id)->all());
        $paper = [];
        foreach ($slots as $slot) {
            $version = $versions->get((string) $slot->question_id);
            abort_if($version === null, 422, 'A question on this paper is no longer filed.');
            $paper[] = ['version' => $version, 'points' => (string) $slot->points];
        }

        return $paper;
    }

    /**
     * One revision per question on the paper, in a single read: a sitting asks a question once, so the
     * newest wording is the one its candidates meet.
     *
     * @param  list<string>  $questionIds
     * @return Collection<string, QuestionVersion>
     */
    private function newestRevisions(array $questionIds): Collection
    {
        return QuestionVersion::query()
            ->whereIn('question_id', $questionIds)
            ->where('revision', fn ($query) => $query->from('question_versions as v')
                ->selectRaw('max(v.revision)')
                ->whereColumn('v.question_id', 'question_versions.question_id'))
            ->get()
            ->keyBy(fn (QuestionVersion $version): string => (string) $version->question_id);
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
