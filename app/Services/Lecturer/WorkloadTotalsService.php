<?php

namespace App\Services\Lecturer;

use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Services\Assessment\PercentPoints;
use Illuminate\Support\Collection;

final class WorkloadTotalsService
{
    /** @return Collection<string, array{enrolled: int, completed: int, released_results: int, average_percent: ?string}> */
    public function forOfferings(Collection $offeringIds): Collection
    {
        if ($offeringIds->isEmpty()) {
            return collect();
        }

        $enrolments = Enrolment::query()
            ->whereIn('offering_id', $offeringIds)
            ->where('status', EnrolmentStatus::Registered->value)
            ->selectRaw('offering_id, COUNT(*) AS enrolled, SUM(CASE WHEN completed_at IS NOT NULL THEN 1 ELSE 0 END) AS completed')
            ->groupBy('offering_id')
            ->get()
            ->keyBy('offering_id');
        $performance = ReleasedResults::in($offeringIds)
            ->selectRaw('e.offering_id, COUNT(*) AS released_results, AVG(g.total_percent) AS average_percent')
            ->groupBy('e.offering_id')
            ->get()
            ->keyBy('offering_id');

        return $offeringIds->mapWithKeys(function (string $offeringId) use ($enrolments, $performance): array {
            return [$offeringId => $this->totals($enrolments->get($offeringId), $performance->get($offeringId))];
        });
    }

    private function totals(?Enrolment $enrolment, ?object $performance): array
    {
        return [
            'enrolled' => (int) ($enrolment?->enrolled ?? 0),
            'completed' => (int) ($enrolment?->completed ?? 0),
            'released_results' => (int) ($performance?->released_results ?? 0),
            'average_percent' => $performance?->average_percent === null
                ? null
                : PercentPoints::of((string) $performance->average_percent),
        ];
    }
}
