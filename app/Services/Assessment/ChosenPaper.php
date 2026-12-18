<?php

namespace App\Services\Assessment;

use App\Models\Examination;
use App\Models\ExamSlot;
use App\Models\Question;
use App\Models\QuestionBank;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Writes the paper the lecturer built: their questions, in their order, at the marks they set.
 *
 * The chosen banks are where the questions were picked from, so a question outside them, or outside the
 * course, is not this paper's to carry. The marks travel as `BigDecimal` and are written as decimal
 * strings, never a float, and they may fall short of the total obtainable but never pass it: a paper that
 * asks for more marks than it can reach would grade a candidate against a total nobody could score.
 *
 * Which revision answers a question is not decided here. {@see ExamPaper} takes it when an attempt opens
 * and records it on the attempt, so a question revised afterwards cannot reach a sitting already scheduled.
 */
final class ChosenPaper
{
    /**
     * @param  list<string>  $bankIds  The banks the paper was built from.
     * @param  list<array{question: string, points: string}>  $rows  The chosen questions in paper order.
     * @return BigDecimal The marks the paper pays out, which never exceed the obtainable total.
     */
    public function compose(Examination $exam, string $course, array $bankIds, array $rows, BigDecimal $obtainable): BigDecimal
    {
        $chosen = $this->questions($course, $bankIds, $rows);
        $marks = $this->marks($rows, $obtainable);
        $offset = (int) ExamSlot::where('exam_id', $exam->id)->max('position');
        foreach ($rows as $step => $row) {
            ExamSlot::forceCreate([
                'exam_id' => $exam->id,
                'position' => $offset + $step + 1,
                'question_id' => $chosen[$row['question']]->id,
                'points' => $marks[$step],
            ]);
        }

        return $this->total($marks);
    }

    /**
     * The named questions, each held for the write along with the banks carrying them, refusing any the chosen
     * banks of this course do not hold.
     *
     * @param  list<string>  $bankIds
     * @param  list<array{question: string, points: string}>  $rows
     * @return Collection<string, Question>
     */
    private function questions(string $course, array $bankIds, array $rows): Collection
    {
        $ids = array_values(array_unique(array_column($rows, 'question')));
        $held = Question::query()
            ->whereHas('bank', fn ($bank) => $bank->where('course_id', $course))
            ->whereIn('bank_id', array_values(array_unique($bankIds)))
            ->whereIn('id', $ids)
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($held->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'paper' => 'Choose the questions from the banks you picked for this course.',
            ]);
        }

        $this->holdBanks($held->pluck('bank_id')->unique()->all());

        return $held;
    }

    /**
     * Hold the row of every bank this paper draws a question from, after the questions themselves.
     *
     * A writer asks whether a bank is scheduled while holding that same row lock, so the lock here is what
     * makes the claim and the freeze decide against one committed state. Without it, a question can be
     * written into a bank this sitting is closing at the same moment. See {@see ScheduledBanks}.
     *
     * @param  list<string>  $bankIds
     */
    private function holdBanks(array $bankIds): void
    {
        QuestionBank::query()->whereIn('id', $bankIds)->lockForUpdate()->get();
    }

    /**
     * The mark of each question in paper order, refusing a paper that pays out more than it can reach.
     *
     * @param  list<array{question: string, points: string}>  $rows
     * @return list<string>
     */
    private function marks(array $rows, BigDecimal $obtainable): array
    {
        $marks = array_map(fn (array $row): string => (string) $this->scale($row['points']), $rows);
        $assigned = $this->total($marks);

        if ($assigned->isGreaterThan($obtainable)) {
            throw ValidationException::withMessages([
                'paper' => sprintf(
                    'The marks assigned (%s) are more than the %s marks this paper can reach. Reduce a mark or raise the total.',
                    DeskPoints::show((string) $assigned),
                    DeskPoints::show((string) $obtainable),
                ),
            ]);
        }

        return $marks;
    }

    /** @param list<string> $marks */
    private function total(array $marks): BigDecimal
    {
        $sum = BigDecimal::zero();
        foreach ($marks as $mark) {
            $sum = $sum->plus($mark);
        }

        return $this->scale($sum);
    }

    /** Marks and totals are kept at the two decimals the desk works in. */
    private function scale(BigDecimal|string $value): BigDecimal
    {
        return BigDecimal::of((string) $value)->toScale(2, RoundingMode::HalfUp);
    }
}
