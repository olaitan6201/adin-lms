<?php

namespace Tests\Support;

use App\Models\AssessmentItem;
use App\Models\Question;
use App\Models\QuestionBank;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The scheduling payload both doors post: the banks the paper was built from, each question the author
 * took from them with the mark they set for it, the total the paper can reach and the window.
 *
 * A test that wants a different paper, a shorter one or one that falls short of the total, builds its own
 * rows with {@see BuildsCbtPaper::paperRows()} or writes them out. The default hands back the whole
 * palette shared out over the marks the item already carries, which is the shape a lecturer reaches for
 * when they take every question a bank holds.
 */
trait BuildsCbtPaper
{
    /**
     * The lecturer door's payload: the window posted in the device zone, which is how a browser sends it.
     *
     * @param  list<string>|null  $banks  Defaults to every bank the taught course holds.
     * @return array<string, mixed>
     */
    private function bankedSitting(string $item, ?array $banks = null, string $title = 'Mid-term'): array
    {
        $banks ??= $this->courseBanks();
        $obtainable = $this->itemMaximum($item);

        return [
            'item' => $item,
            'title' => $title,
            'opens_at' => now()->timezone('Africa/Lagos')->subHour()->toIso8601String(),
            'closes_at' => now()->timezone('Africa/Lagos')->addHour()->toIso8601String(),
            'duration_seconds' => 600,
            'shuffle_choices' => true,
            'shuffle_questions' => true,
            'banks' => $banks,
            'obtainable' => $obtainable,
            'paper' => $this->paperRows($banks, $obtainable),
        ];
    }

    /**
     * The officer door's payload: the same paper and window, posted with the keys the officer form uses.
     *
     * @param  list<string>  $banks
     * @return array<string, mixed>
     */
    private function officerSitting(string $item, array $banks, string $title = 'Mid-term'): array
    {
        $obtainable = $this->itemMaximum($item);

        return [
            'item' => $item,
            'title' => $title,
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
            'duration_seconds' => 600,
            'shuffle' => false,
            'shuffle_questions' => false,
            'banks' => $banks,
            'obtainable' => $obtainable,
            'paper' => $this->paperRows($banks, $obtainable),
        ];
    }

    /**
     * The questions the named banks hold, in bank then filing order, each carrying an equal share of the
     * total with the remainder on the last row so the paper reaches it exactly.
     *
     * @param  list<string>  $banks
     * @return list<array{question: string, points: string}>
     */
    private function paperRows(array $banks, string $obtainable): array
    {
        $chosen = $this->bankedQuestions($banks);

        if ($chosen === []) {
            return [];
        }

        $share = $this->divide($obtainable, count($chosen));
        $rows = [];
        foreach ($chosen as $step => $question) {
            $rows[] = ['question' => $question, 'points' => $share[$step]];
        }

        return $rows;
    }

    /**
     * The marks of a paper that reaches its total, shared out to the hundredth.
     *
     * @return list<string>
     */
    private function divide(string $obtainable, int $count): array
    {
        $unit = BigDecimal::of($obtainable)->dividedBy($count, 2, RoundingMode::Down);
        $paid = BigDecimal::zero();
        $marks = [];
        foreach (range(1, $count) as $step) {
            $marks[] = $step === $count
                ? (string) BigDecimal::of($obtainable)->minus($paid)
                : (string) $unit;
            $paid = $paid->plus($marks[$step - 1]);
        }

        return $marks;
    }

    /**
     * Every question the named banks hold, the banks in the order the payload lists them.
     *
     * @param  list<string>  $banks
     * @return list<string>
     */
    private function bankedQuestions(array $banks): array
    {
        $chosen = [];
        foreach ($banks as $bank) {
            $held = Question::where('bank_id', $bank)->orderBy('id')->pluck('id')->all();
            foreach ($held as $id) {
                $chosen[] = (string) $id;
            }
        }

        return $chosen;
    }

    /** The marks the item is worth today, at the two decimals the desk posts them in. */
    private function itemMaximum(string $item): string
    {
        $maximum = (string) AssessmentItem::findOrFail($item)->maximum_score;

        return (string) BigDecimal::of($maximum)->toScale(2, RoundingMode::HalfUp);
    }

    /** @return list<string> */
    private function courseBanks(): array
    {
        return array_map(
            fn (mixed $id): string => (string) $id,
            QuestionBank::where('course_id', $this->offering->curriculumCourse->course_id)->pluck('id')->all(),
        );
    }
}
