<?php

namespace App\Services\Lecturer;

use App\Enums\EnrolmentStatus;
use App\Services\Assessment\PercentPoints;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class LecturerOverviewPerformance
{
    public function __construct(private readonly LecturerOverviewRates $rates) {}

    /**
     * @param  list<string>  $offeringIds
     * @param  array<string, string>  $codes
     * @param  array<string, int>  $enrolled
     * @return array{
     *     subtitle: string,
     *     series: ?array{labels: list<string>, pointLabels: list<string>, values: list<int>},
     *     rates: list<array{id: string, label: string, value: int, color: string}>,
     *     basis: string,
     *     mean: ?string
     * }
     */
    public function build(array $offeringIds, array $codes, array $enrolled): array
    {
        if ($offeringIds === []) {
            return $this->empty();
        }

        $buckets = $this->buckets($offeringIds);
        $overall = $this->released($offeringIds)
            ->selectRaw('AVG(grades.total_percent) as mean, COUNT(*) as released')
            ->first();
        $series = $this->series($buckets);
        $rates = $this->rates->build($offeringIds, $codes, $enrolled);
        $released = (int) ($overall?->released ?? 0);

        return [
            'subtitle' => $this->subtitle($series !== null, $rates !== []),
            'series' => $series,
            'rates' => $rates,
            'basis' => $this->basis($series !== null, $rates !== []),
            'mean' => $released === 0 ? null : PercentPoints::of((string) $overall->mean),
        ];
    }

    /**
     * Groups the released results by calendar week without a per-engine SQL date function.
     *
     * The chart only needs the week a result fell in and its earliest release, and no week expression
     * is portable across SQLite, MySQL and PostgreSQL: strftime is SQLite-only, YEARWEEK is MySQL-only.
     * Grouping the already scoped rows here keeps one reading path for every supported engine.
     *
     * @param  list<string>  $offeringIds
     * @return Collection<int, object{mean: float, first_published: string}>
     */
    private function buckets(array $offeringIds): Collection
    {
        $rows = $this->released($offeringIds)
            ->orderBy('grades.published_at')
            ->get(['grades.published_at', 'grades.total_percent']);
        $grouped = [];

        foreach ($rows as $row) {
            $week = Carbon::parse($row->published_at)
                ->timezone(config('app.timezone'))
                ->startOfWeek(Carbon::MONDAY)
                ->getTimestamp();

            if (! isset($grouped[$week])) {
                $grouped[$week] = ['earliest' => $row->published_at, 'scores' => []];
            }

            $grouped[$week]['scores'][] = (float) $row->total_percent;
        }

        ksort($grouped);

        return collect($grouped)
            ->values()
            ->map(
                fn (array $bucket): object => (object) [
                    'mean' => array_sum($bucket['scores']) / count($bucket['scores']),
                    'first_published' => $bucket['earliest'],
                ],
            );
    }

    /** @param list<string> $offeringIds */
    private function released(array $offeringIds): Builder
    {
        return DB::table('grades')
            ->join('enrolments', 'enrolments.id', '=', 'grades.enrolment_id')
            ->whereIn('enrolments.offering_id', $offeringIds)
            ->where('enrolments.status', EnrolmentStatus::Registered->value)
            ->whereNotNull('grades.approved_at')
            ->where('grades.published_at', '<=', now())
            ->whereNotExists(fn (Builder $later): Builder => $later
                ->selectRaw('1')
                ->from('grades as later_grades')
                ->whereColumn('later_grades.enrolment_id', 'grades.enrolment_id')
                ->whereColumn('later_grades.revision', '>', 'grades.revision')
                ->whereNotNull('later_grades.approved_at')
                ->where('later_grades.published_at', '<=', now()));
    }

    /**
     * @param  Collection<int, object>  $buckets
     * @return ?array{labels: list<string>, pointLabels: list<string>, values: list<float>}
     */
    private function series($buckets): ?array
    {
        if ($buckets->count() < 2) {
            return null;
        }

        $labels = [];
        $pointLabels = [];
        $values = [];
        foreach ($buckets->values() as $index => $bucket) {
            $labels[] = 'W'.($index + 1);
            $pointLabels[] = 'Week of '.Carbon::parse($bucket->first_published)->timezone(config('app.timezone'))->format('j M');
            $values[] = (float) PercentPoints::of((string) $bucket->mean);
        }

        return ['labels' => $labels, 'pointLabels' => $pointLabels, 'values' => $values];
    }

    private function subtitle(bool $series, bool $rates): string
    {
        return match (true) {
            $series && $rates => 'Mean score from released results and participation rates by course',
            $series => 'Mean score from released results',
            $rates => 'Participation rates by course',
            default => 'No released results yet',
        };
    }

    private function basis(bool $series, bool $rates): string
    {
        $basis = $series
            ? 'Mean score uses the latest approved result published to students, grouped by the week it was released.'
            : 'No released result is available to chart yet.';

        return $rates
            ? $basis.' Submission rate counts distinct submissions over registered enrolments.'
            : $basis;
    }

    /** @return array{subtitle: string, series: null, rates: list<array{id: string, label: string, value: int, color: string}>, basis: string, mean: null} */
    private function empty(): array
    {
        return [
            'subtitle' => 'No released results yet',
            'series' => null,
            'rates' => [],
            'basis' => 'No released result is available to chart yet.',
            'mean' => null,
        ];
    }
}
