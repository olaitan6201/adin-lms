<?php

namespace App\Services\Assessment;

use App\Models\QuestionBank;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A question bank stops being writable the moment an examination sitting carries one of its questions.
 *
 * The sitting must reproduce the exact paper it was built from, so a bank whose question is on one is
 * closed: nothing added, no revision filed, nothing removed. The association is a single edge — a paper
 * names its questions, and a question names its bank. That join is the whole predicate, so the freeze is
 * derived here rather than stored; it cannot drift from the sittings it describes.
 *
 * Attaching a bank to another sitting stays allowed: that reads the bank, it does not change it. Both sides
 * take the bank's row lock first, so the count and the write decide against one committed state.
 */
final class ScheduledBanks
{
    /**
     * How many scheduled sittings carry a question of each bank.
     *
     * @param  list<string>  $bankIds
     * @return array<string, int>
     */
    public function sittings(array $bankIds): array
    {
        if ($bankIds === []) {
            return [];
        }

        return DB::table('exam_slots')
            ->join('questions as question', 'question.id', '=', 'exam_slots.question_id')
            ->whereIn('question.bank_id', $bankIds)
            ->groupBy('question.bank_id')
            ->selectRaw('question.bank_id as bank, count(distinct exam_slots.exam_id) as sittings')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->bank => (int) $row->sittings])
            ->all();
    }

    /**
     * Refuse to change a bank a sitting already depends on.
     *
     * @param  string  $field  Which input the desk should blame for the refusal.
     */
    public function refuse(QuestionBank $bank, string $field = 'bank'): void
    {
        $sittings = $this->sittings([$bank->id])[$bank->id] ?? 0;

        if ($sittings === 0) {
            return;
        }

        throw ValidationException::withMessages([
            $field => sprintf(
                '"%s" is used by %d scheduled %s, so its questions can no longer be added to, revised or removed.',
                $bank->topic,
                $sittings,
                $sittings === 1 ? 'examination' : 'examinations',
            ),
        ]);
    }
}
