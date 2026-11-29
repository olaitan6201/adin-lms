<?php

namespace App\Services\Admin;

use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Gradebook;
use App\Services\Assessment\DeskPoints;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Score change history for a gradebook: each recorded revision with the value it replaced, its
 * author and the reason kept with it.
 */
final class GradebookHistory
{
    /** @return list<array{when: string, who: string, change: string, reason: string}> */
    public function for(Gradebook $book, int $limit = 25): array
    {
        $items = AssessmentItem::where('gradebook_id', $book->id)->pluck('id');
        if ($items->isEmpty()) {
            return [];
        }

        $scores = AssessmentScore::whereIn('item_id', $items)
            ->with(['item:id,title', 'changedBy:id,full_name', 'enrolment.student:id,matric_number'])
            ->orderByDesc('changed_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
        $before = $this->priorRevisions($scores);

        return $scores->map(fn (AssessmentScore $score): array => [
            'when' => $score->changed_at->timezone(config('app.timezone'))->format('d M Y, H:i'),
            'who' => $score->changedBy?->full_name ?? 'System',
            'change' => $this->describe($score, $before),
            'reason' => $score->reason,
        ])->all();
    }

    /**
     * Reads exactly the revision each change replaced, one indexed lookup per change on the page.
     *
     * @param  Collection<int, AssessmentScore>  $scores
     * @return Collection<string, string>
     */
    private function priorRevisions(Collection $scores): Collection
    {
        $wanted = $scores->filter(fn (AssessmentScore $score): bool => (int) $score->revision > 1);

        if ($wanted->isEmpty()) {
            return collect();
        }

        return AssessmentScore::query()
            ->where(function (Builder $query) use ($wanted): void {
                foreach ($wanted as $score) {
                    $query->orWhere(function (Builder $clause) use ($score): void {
                        $clause->where('item_id', $score->item_id)
                            ->where('enrolment_id', $score->enrolment_id)
                            ->where('revision', (int) $score->revision - 1);
                    });
                }
            })
            ->get(['item_id', 'enrolment_id', 'revision', 'points'])
            ->mapWithKeys(fn (AssessmentScore $score): array => [
                $this->key($score->item_id, $score->enrolment_id, (int) $score->revision) => (string) $score->points,
            ]);
    }

    /** @param Collection<string, string> $before */
    private function describe(AssessmentScore $score, Collection $before): string
    {
        $previous = $before->get($this->key(
            $score->item_id,
            $score->enrolment_id,
            (int) $score->revision - 1,
        ));

        return collect([$score->item?->title, $score->enrolment?->student?->matric_number])
            ->filter()
            ->implode(' · ')
            .': '.($previous === null ? 'new' : DeskPoints::show($previous))
            .' → '.DeskPoints::show((string) $score->points);
    }

    private function key(string $item, string $enrolment, int $revision): string
    {
        return $item.'-'.$enrolment.'-'.$revision;
    }
}
