<?php

namespace App\Services\Assessment;

use App\Models\QuestionBank;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A question bank stops being writable the moment an examination sitting is built on it.
 *
 * The sitting must reproduce the exact paper it drew, so a bank that answers for one is closed: nothing
 * added, no revision filed, nothing removed. The association has only two edges, both on `exam_slots` —
 * `draw_from_bank_id` for a slot drawn at random, and `fixed_version_id` reaching the bank through that
 * version's question. Those two columns are the whole predicate, so the freeze is derived here rather than
 * stored; it cannot drift from the sittings it describes.
 *
 * Attaching a bank to another sitting stays allowed: that reads the bank, it does not change it. Both sides
 * take the bank's row lock first, so the count and the write decide against one committed state.
 */
final class ScheduledBanks
{
    /**
     * How many scheduled sittings each bank answers for.
     *
     * @param  list<string>  $bankIds
     * @return array<string, int>
     */
    public function sittings(array $bankIds, ?string $exceptSitting = null): array
    {
        if ($bankIds === []) {
            return [];
        }

        $edge = 'coalesce(exam_slots.draw_from_bank_id, questions.bank_id)';

        return DB::table('exam_slots')
            ->leftJoin('question_versions', 'question_versions.id', '=', 'exam_slots.fixed_version_id')
            ->leftJoin('questions', 'questions.id', '=', 'question_versions.question_id')
            ->when($exceptSitting !== null, fn ($query) => $query->where('exam_slots.exam_id', '!=', $exceptSitting))
            ->whereIn(DB::raw($edge), $bankIds)
            ->groupByRaw($edge)
            ->selectRaw("{$edge} as bank, count(distinct exam_slots.exam_id) as sittings")
            ->get()
            ->filter(fn (object $row): bool => $row->bank !== null)
            ->mapWithKeys(fn (object $row): array => [(string) $row->bank => (int) $row->sittings])
            ->all();
    }

    /**
     * Refuse to change a bank a sitting already depends on.
     *
     * @param  string  $field  Which input the desk should blame for the refusal.
     * @param  string|null  $exceptSitting  The sitting being authored, whose own rows are not yet a claim.
     */
    public function refuse(QuestionBank $bank, string $field = 'bank', ?string $exceptSitting = null): void
    {
        $sittings = $this->sittings([$bank->id], $exceptSitting)[$bank->id] ?? 0;

        if ($sittings === 0) {
            return;
        }

        throw ValidationException::withMessages([
            $field => sprintf(
                '"%s" is drawn on by %d scheduled %s, so its questions can no longer be added to, revised or removed.',
                $bank->topic,
                $sittings,
                $sittings === 1 ? 'examination' : 'examinations',
            ),
        ]);
    }
}
