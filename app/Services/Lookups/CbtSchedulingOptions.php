<?php

namespace App\Services\Lookups;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\Offering;
use App\Models\QuestionBank;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The sources a scheduling drawer answers with once an offering is chosen: the examination items that
 * course's gradebook has not scheduled yet, and the question banks its course holds.
 *
 * A null offering is nobody's course, so both lookups answer with an empty list rather than the estate.
 */
final class CbtSchedulingOptions
{
    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function items(string $query, ?Offering $offering): array
    {
        if ($offering === null) {
            return [];
        }

        return AssessmentItem::query()
            ->where('kind', ItemKind::Exam->value)
            ->whereHas('gradebook', fn (Builder $book) => $book->where('offering_id', $offering->id))
            ->whereNotExists(fn (QueryBuilder $built) => $built->selectRaw('1')
                ->from('examinations')
                ->whereColumn('examinations.item_id', 'assessment_items.id'))
            ->where(fn (Builder $item) => LikeSearch::contains($item, 'title', $query))
            ->orderBy('title')
            ->limit(20)
            ->get()
            ->map(fn (AssessmentItem $item): array => [
                'value' => $item->id,
                'label' => $item->title,
                'description' => $offering->external_offering_id,
            ])
            ->all();
    }

    /**
     * A course may hold several banks, so this is the multi-select source a sitting picks its questions from.
     *
     * @param  string|null  $courseId  The course whose banks may be named, or null when none was chosen.
     * @param  string|null  $reference  What the desk calls the record the course was reached through.
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function banks(string $query, ?string $courseId, ?string $reference = null): array
    {
        if ($courseId === null) {
            return [];
        }

        return QuestionBank::query()
            ->where('course_id', $courseId)
            ->where(fn (Builder $bank) => LikeSearch::contains($bank, 'topic', $query))
            ->orderBy('topic')
            ->limit(20)
            ->get()
            ->map(fn (QuestionBank $bank): array => [
                'value' => $bank->id,
                'label' => $bank->topic,
                'description' => $reference,
            ])
            ->all();
    }
}
