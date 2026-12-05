<?php

namespace App\Services\Assessment;

use App\Models\EntryCohort;
use App\Models\GradeBoundary;
use App\Models\GradingPolicy;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads the grade boundaries a policy version pinned for one admission set. A policy activated
 * against set scales holds one group of rows per set; a policy activated before sets existed keeps
 * a single NULL-cohort group that every learner still reads.
 */
final class GradeBands
{
    /** @return Builder<GradeBoundary> */
    public function forPolicy(string $policyId, ?EntryCohort $set): Builder
    {
        $query = GradeBoundary::query()->where('policy_id', $policyId);

        if (! $this->isGrouped($policyId)) {
            return $query->whereNull('entry_cohort_id');
        }

        return $set === null
            ? $query->whereRaw('1 = 0')
            : $query->where('entry_cohort_id', $set->id);
    }

    public function isGrouped(string $policyId): bool
    {
        return GradeBoundary::query()
            ->where('policy_id', $policyId)
            ->whereNotNull('entry_cohort_id')
            ->exists();
    }

    /**
     * @return list<array{grade: string, minimum: string, points: ?string}>
     */
    public function rows(string $policyId, ?EntryCohort $set, bool $withPoints = false): array
    {
        $columns = $withPoints ? ['grade', 'minimum_percent', 'points'] : ['grade', 'minimum_percent'];

        return $this->forPolicy($policyId, $set)
            ->orderByDesc('minimum_percent')
            ->get($columns)
            ->map(fn (GradeBoundary $boundary): array => [
                'grade' => $boundary->grade,
                'minimum' => (string) $boundary->minimum_percent,
                'points' => $withPoints && $boundary->points !== null ? (string) $boundary->points : null,
            ])
            ->all();
    }

    /**
     * The policy's grouped rows, one entry per pinned set, highest band first.
     *
     * @return list<array{
     *     id: string,
     *     code: string,
     *     label: string,
     *     version: ?int,
     *     bands: list<array{grade: string, minimum: string, points: ?string}>
     * }>
     */
    public function grouped(GradingPolicy $policy): array
    {
        $rows = GradeBoundary::query()
            ->where('policy_id', $policy->id)
            ->whereNotNull('entry_cohort_id')
            ->orderByDesc('minimum_percent')
            ->get();
        if ($rows->isEmpty()) {
            return [];
        }

        $versions = (array) ($policy->scale_versions ?? []);
        $cohorts = EntryCohort::query()
            ->whereIn('id', $rows->pluck('entry_cohort_id')->unique()->values())
            ->orderBy('code')
            ->get();

        return $cohorts->map(fn (EntryCohort $cohort): array => [
            'id' => $cohort->id,
            'code' => $cohort->code,
            'label' => $cohort->label,
            'version' => isset($versions[$cohort->id]) ? (int) $versions[$cohort->id] : null,
            'bands' => $rows->where('entry_cohort_id', $cohort->id)->values()
                ->map(fn (GradeBoundary $boundary): array => [
                    'grade' => $boundary->grade,
                    'minimum' => (string) $boundary->minimum_percent,
                    'points' => $boundary->points === null ? null : (string) $boundary->points,
                ])
                ->all(),
        ])->values()->all();
    }
}
