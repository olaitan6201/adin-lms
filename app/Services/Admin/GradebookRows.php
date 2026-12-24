<?php

namespace App\Services\Admin;

use App\Enums\Assessment\ResultState;
use App\Enums\EnrolmentStatus;
use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Services\Assessment\DeskPoints;
use App\Services\Assessment\PercentPoints;
use Illuminate\Support\Collection;

/**
 * Admin gradebook score sheet: every registered learner with the mark recorded against each
 * assessment item and the standing of the newest computed result for that learner.
 */
final class GradebookRows
{
    /** @return array{columns: list<array<string, string>>, rows: list<array<string, mixed>>, counts: array<string, int>} */
    public function for(Gradebook $book): array
    {
        $items = AssessmentItem::where('gradebook_id', $book->id)->orderBy('id')->get();
        $roster = Enrolment::where('offering_id', $book->offering_id)
            ->where('status', EnrolmentStatus::Registered->value)
            ->with(['student:id,matric_number,user_id', 'student.user:id,full_name'])
            ->orderBy('id')
            ->get(['id', 'student_id']);
        $marks = $this->marks($items->modelKeys(), $roster->modelKeys());
        $results = $this->results($book, $roster->modelKeys());
        $released = $this->released($results);

        $rows = $roster->map(function (Enrolment $enrolment) use ($items, $marks, $results, $released): array {
            $grade = $results->get($enrolment->id);
            $isReleased = $grade !== null && $released->contains($grade->id);

            return [
                'id' => $enrolment->id,
                'student' => $enrolment->student?->user?->full_name ?? 'Unassigned learner',
                'matric' => $enrolment->student?->matric_number ?? '—',
                'marks' => $items
                    ->map(fn (AssessmentItem $item): string => $this->mark($marks, $enrolment->id, $item->id))
                    ->all(),
                'total' => $grade === null ? null : DeskPoints::show((string) $grade->total_percent).'%',
                'grade' => $grade?->grade,
                'state' => $grade === null ? null : ResultState::for($grade->moderation_status, $isReleased)->value,
                'evidence' => $grade?->id === null
                    ? null
                    : route('assessment.evidence', ['grade' => $grade->id], absolute: false),
                'sheet' => $grade === null || ! $isReleased
                    ? null
                    : route('assessment.sheet', ['grade' => $grade->id], absolute: false),
            ];
        })->all();

        return [
            'columns' => $items->map(fn (AssessmentItem $item): array => [
                'id' => (string) $item->id,
                'title' => $item->title,
                'short' => $this->shorten($item->title),
                'maximum' => DeskPoints::show((string) $item->maximum_score),
                'kind' => $item->kind->value,
            ])->all(),
            'rows' => $rows,
            'counts' => $this->counts($results, $released, count($rows)),
        ];
    }

    /**
     * The items the sheet is marked against, with the weight, ceiling and rubric each one carries.
     *
     * @return array{total: string, weights: list<array<string, mixed>>}
     */
    public function weights(Gradebook $book): array
    {
        $items = AssessmentItem::where('gradebook_id', $book->id)->orderBy('id')->get();
        $sum = $items->sum(fn (AssessmentItem $item): float => (float) $item->weight_percent);

        return [
            'total' => PercentPoints::shown((string) $sum).'%',
            'weights' => $items->map(fn (AssessmentItem $item): array => [
                'id' => (string) $item->id,
                'component' => $item->component_id,
                'item' => $item->title,
                'kind' => $item->kind->value,
                'weight' => PercentPoints::shown((string) $item->weight_percent).'%',
                'maximum' => DeskPoints::show((string) $item->maximum_score),
                'criteria' => collect($item->rubric['criteria'] ?? [])->map(fn (array $criterion): array => [
                    'title' => $criterion['title'],
                    'marks' => DeskPoints::show($this->highest($criterion)),
                    'levels' => (string) count($criterion['levels'] ?? []),
                ])->all(),
            ])->all(),
        ];
    }

    /** @param array<string, mixed> $criterion */
    private function highest(array $criterion): string
    {
        $points = collect($criterion['levels'] ?? [])->map(fn (array $level): float => (float) $level['points']);

        return (string) ($points->max() ?? 0);
    }

    /**
     * The shape the desk renders before a course is chosen.
     *
     * @return array{columns: list<array<string, string>>, rows: list<array<string, mixed>>, counts: array<string, int>}
     */
    public function blank(): array
    {
        return [
            'columns' => [],
            'rows' => [],
            'counts' => $this->counts(collect(), collect(), 0),
        ];
    }

    /** @param list<string> $itemIds @param list<string> $rosterIds @return Collection<string, Collection<string, string>> */
    private function marks(array $itemIds, array $rosterIds): Collection
    {
        if ($itemIds === [] || $rosterIds === []) {
            return collect();
        }

        return AssessmentScore::newestRevision(['item_id', 'enrolment_id'], function ($ledger) use ($itemIds, $rosterIds): void {
            $ledger->whereIn('item_id', $itemIds)->whereIn('enrolment_id', $rosterIds);
        })
            ->get(['item_id', 'enrolment_id', 'points'])
            ->groupBy('enrolment_id')
            ->map(fn (Collection $scores): Collection => $scores->pluck('points', 'item_id'));
    }

    /** @param list<string> $rosterIds @return Collection<string, Grade> */
    private function results(Gradebook $book, array $rosterIds): Collection
    {
        if ($rosterIds === []) {
            return collect();
        }

        return Grade::newestRevision(['enrolment_id'], function ($ledger) use ($book, $rosterIds): void {
            $ledger->where('policy_id', $book->policy_id)->whereIn('enrolment_id', $rosterIds);
        })
            ->get(['id', 'enrolment_id', 'grade', 'total_percent', 'moderation_status', 'published_at'])
            ->keyBy('enrolment_id');
    }

    /**
     * Release is decided by the domain query the result sheet endpoint uses, not by a local guess.
     *
     * @param  Collection<string, Grade>  $results
     * @return Collection<int, string>
     */
    private function released(Collection $results): Collection
    {
        if ($results->isEmpty()) {
            return collect();
        }

        return Grade::published()->whereIn('id', $results->pluck('id'))->pluck('id');
    }

    /**
     * @param  Collection<string, Grade>  $results
     * @param  Collection<int, string>  $released
     * @return array<string, int>
     */
    private function counts(Collection $results, Collection $released, int $learners): array
    {
        $states = $results->map(fn (Grade $grade): string => ResultState::for(
            $grade->moderation_status,
            $released->contains($grade->id),
        )->value)->countBy();

        return [
            'learners' => $learners,
            'uncomputed' => max($learners - $results->count(), 0),
            ResultState::Computed->value => $states[ResultState::Computed->value] ?? 0,
            ResultState::CorrectionRequested->value => $states[ResultState::CorrectionRequested->value] ?? 0,
            ResultState::Approved->value => $states[ResultState::Approved->value] ?? 0,
            ResultState::Published->value => $states[ResultState::Published->value] ?? 0,
        ];
    }

    /** @param Collection<string, Collection<string, string>> $marks */
    private function mark(Collection $marks, string $enrolment, string $item): string
    {
        $points = $marks->get($enrolment)?->get($item);

        return $points === null ? '—' : DeskPoints::show((string) $points);
    }

    private function shorten(string $title): string
    {
        return str($title)->limit(9);
    }
}
