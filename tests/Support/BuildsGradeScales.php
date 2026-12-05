<?php

namespace Tests\Support;

use App\Models\GradeBoundary;
use App\Services\Assessment\DeskPoints;
use Illuminate\Support\Collection;

trait BuildsGradeScales
{
    /** @param list<array{minimum: string, grade: string, points: string}> $boundaries */
    protected function saveScale(string $session, array $boundaries): void
    {
        $this->as($this->officer)
            ->put('/admin/grade-boundaries', ['session' => $session, 'boundaries' => $boundaries])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    /** @return array<string, string> */
    protected function storedBands(string $policyId, ?string $set = null): array
    {
        return $this->storedRows($policyId, $set)
            ->mapWithKeys(fn (GradeBoundary $band): array => [
                $band->grade => DeskPoints::show((string) $band->minimum_percent),
            ])
            ->all();
    }

    /** @return array<string, string> */
    protected function storedPoints(string $policyId, ?string $set = null): array
    {
        return $this->storedRows($policyId, $set)
            ->mapWithKeys(fn (GradeBoundary $band): array => [
                $band->grade => DeskPoints::show($band->points === null ? null : (string) $band->points),
            ])
            ->all();
    }

    private function storedRows(string $policyId, ?string $set): Collection
    {
        return GradeBoundary::where('policy_id', $policyId)
            ->when($set !== null, fn ($query) => $query->where('entry_cohort_id', $set))
            ->orderByDesc('minimum_percent')
            ->get();
    }
}
