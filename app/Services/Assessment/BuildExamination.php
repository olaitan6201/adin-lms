<?php

namespace App\Services\Assessment;

use App\Models\AssessmentItem;
use App\Models\Examination;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Opens a sitting on an unconfigured examination item and files the paper its author built.
 *
 * A sitting is attempted once. The `max_attempts` column stays because every attempt check already reads
 * it, but the desk no longer asks the lecturer for a number: one sitting, one paper, and an accommodation
 * is the only way a candidate reaches the sitting a second time.
 */
class BuildExamination
{
    /** A sitting is attempted once: an approved accommodation is the only way a candidate goes again. */
    private const ATTEMPTS = 1;

    public function __construct(private ChosenPaper $paper) {}

    /**
     * @param  array{opens_at: mixed, closes_at: mixed, duration_seconds: mixed, shuffle?: mixed, shuffle_questions?: mixed, banks?: mixed, obtainable: mixed, paper?: mixed}  $data
     */
    public function run(AssessmentItem $item, array $data): void
    {
        DB::transaction(function () use ($item, $data) {
            AssessmentItem::lockForUpdate()->findOrFail($item->id);
            abort_if(Examination::where('item_id', $item->id)->exists(), 409);
            $exam = Examination::forceCreate($this->sitting($item, $data));
            $this->paper->compose(
                $exam,
                (string) $item->courseId(),
                array_values((array) ($data['banks'] ?? [])),
                $this->rows($data),
                BigDecimal::of((string) $data['obtainable']),
            );
        }, 3);
    }

    /**
     * The chosen questions in the order the desk listed them, each with the mark its author set.
     *
     * @return list<array{question: string, points: string}>
     */
    private function rows(array $data): array
    {
        return array_values(array_map(
            fn (array $row): array => ['question' => (string) $row['question'], 'points' => (string) $row['points']],
            (array) ($data['paper'] ?? []),
        ));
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
