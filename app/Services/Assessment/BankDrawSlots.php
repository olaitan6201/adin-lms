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
 * Composes a sitting's blueprint from the question banks the lecturer scheduled.
 *
 * The lecturer chooses banks and nothing else: the desk never names a question, a revision or a slot.
 * This service decides the shape of the paper — every scheduled bank contributes the same number of
 * questions, set by the thinnest bank — and pays the item maximum out over those questions in whole
 * hundredths, so the paper totals the maximum exactly. Marks travel as `BigDecimal` and are written as
 * decimal strings; never a float.
 *
 * Which revision answers a slot is not decided here. {@see ExamPaper} draws it when an attempt opens and
 * records it on the attempt, so one blueprint hands different candidates different questions while every
 * result stays reproducible against the candidate record.
 */
final class BankDrawSlots
{
    /** The most questions one bank contributes, however large the bank is. */
    private const PER_BANK = 20;

    /** The longest paper a sitting carries, matching the exchange package ceiling. */
    private const LIMIT = 200;

    /**
     * @param  list<string>  $bankIds  The banks the sitting is scheduled against, in paper order.
     * @return BigDecimal The marks the composed paper is worth, which is the item maximum.
     */
    public function compose(Examination $exam, string $course, array $bankIds, BigDecimal $maximum): BigDecimal
    {
        $banks = $this->banks($course, $bankIds);
        $each = $this->questions($banks, $maximum);
        $marks = $this->marks($maximum, $each * $banks->count());
        $offset = (int) ExamSlot::where('exam_id', $exam->id)->max('position');
        $total = BigDecimal::zero();
        foreach ($banks as $index => $bank) {
            foreach (array_slice($marks, $index * $each, $each) as $step => $points) {
                ExamSlot::forceCreate([
                    'exam_id' => $exam->id,
                    'position' => $offset + $index * $each + $step + 1,
                    'draw_from_bank_id' => $bank->id,
                    'points' => $points,
                ]);
                $total = $total->plus($points);
            }
        }

        return $total;
    }

    /**
     * The scheduled banks, each held for the write, refusing any id the course does not own.
     *
     * @param  list<string>  $bankIds
     * @return Collection<int, QuestionBank>
     */
    private function banks(string $course, array $bankIds): Collection
    {
        $ids = array_values(array_unique($bankIds));
        $owned = QuestionBank::where('course_id', $course)->lockForUpdate()->whereIn('id', $ids)->get()->keyBy('id');
        $banks = collect($ids)->map(fn (string $id): ?QuestionBank => $owned->get($id))->filter()->values();
        if ($banks->isEmpty() || $banks->count() !== count($ids)) {
            throw ValidationException::withMessages(['banks' => 'Choose the question banks this course holds.']);
        }

        return $banks;
    }

    /**
     * Questions per bank. The thinnest bank sets the pace so every bank is drawn on evenly, the paper
     * stays inside its length ceiling, and every question still carries a hundredth of a mark.
     *
     * @param  Collection<int, QuestionBank>  $banks
     */
    private function questions(Collection $banks, BigDecimal $maximum): int
    {
        $held = $this->held($banks->pluck('id')->all());
        $thinnest = min(array_map(fn (string $id): int => $held[$id] ?? 0, $banks->pluck('id')->all()));
        if ($thinnest < 1) {
            throw ValidationException::withMessages(['banks' => 'Add questions to every chosen bank before scheduling.']);
        }

        $pennies = $maximum->multipliedBy(100)->toScale(0, RoundingMode::Down)->toInt();
        $each = min($thinnest, self::PER_BANK, intdiv(self::LIMIT, $banks->count()), intdiv($pennies, $banks->count()));
        if ($each < 1) {
            throw ValidationException::withMessages(['banks' => 'This item maximum cannot pay a mark for each question the banks supply.']);
        }

        return $each;
    }

    /**
     * @param  list<string>  $bankIds
     * @return array<string, int>
     */
    private function held(array $bankIds): array
    {
        return Question::query()
            ->whereIn('bank_id', $bankIds)
            ->selectRaw('bank_id, count(*) as held')
            ->groupBy('bank_id')
            ->pluck('held', 'bank_id')
            ->mapWithKeys(fn ($count, string $id): array => [$id => (int) $count])
            ->all();
    }

    /**
     * The mark of each slot in paper order: the maximum shared out in whole hundredths with the leftover
     * hundredths on the leading questions, and the last question closing the paper so the slots always
     * total the maximum exactly.
     *
     * @return list<string>
     */
    private function marks(BigDecimal $maximum, int $count): array
    {
        $unit = $maximum->dividedBy($count, 2, RoundingMode::Down);
        $extra = $maximum->minus($unit->multipliedBy($count))->multipliedBy(100)->toScale(0, RoundingMode::Down)->toInt();
        $marks = [];
        $paid = BigDecimal::zero();
        for ($index = 0; $index < $count; $index++) {
            $marks[] = $index === $count - 1
                ? (string) $maximum->minus($paid)
                : (string) ($index < $extra ? $unit->plus('0.01') : $unit);
            $paid = $paid->plus($marks[$index]);
        }

        return $marks;
    }
}
