<?php

namespace App\Services\Assessment;

use App\Models\AssessmentItem;
use App\Models\Examination;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opens a sitting on an unconfigured examination item and composes its paper from the chosen banks.
 *
 * A sitting is attempted once. The `max_attempts` column stays because every attempt check already reads
 * it, but the desk no longer asks the lecturer for a number: one sitting, one paper, and an accommodation
 * is the only way a candidate reaches the sitting a second time.
 */
class BuildExamination
{
    /** A sitting is attempted once: an approved accommodation is the only way a candidate goes again. */
    private const ATTEMPTS = 1;

    public function __construct(private BankDrawSlots $slots) {}

    /**
     * @param  array{opens_at: mixed, closes_at: mixed, duration_seconds: mixed, shuffle?: mixed, shuffle_questions?: mixed, banks?: mixed}  $data
     */
    public function run(AssessmentItem $item, array $data): void
    {
        DB::transaction(function () use ($item, $data) {
            AssessmentItem::lockForUpdate()->findOrFail($item->id);
            abort_if(Examination::where('item_id', $item->id)->exists(), 409);
            $exam = Examination::forceCreate($this->sitting($item, $data));
            $maximum = BigDecimal::of((string) $item->maximum_score);
            $marks = $this->slots->compose($exam, (string) $item->courseId(), array_values((array) ($data['banks'] ?? [])), $maximum);
            if (! $marks->isEqualTo($maximum)) {
                throw ValidationException::withMessages(['banks' => 'The drawn paper must add up to the item maximum.']);
            }
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sitting(AssessmentItem $item, array $data): array
    {
        return [
            'item_id' => $item->id,
            'opens_at' => $data['opens_at'],
            'closes_at' => $data['closes_at'],
            'duration_seconds' => $data['duration_seconds'],
            'max_attempts' => self::ATTEMPTS,
            'shuffle_options' => (bool) ($data['shuffle'] ?? false),
            'shuffle_questions' => (bool) ($data['shuffle_questions'] ?? false),
        ];
    }
}
