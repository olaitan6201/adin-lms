<?php

namespace App\Services\Lecturer;

use App\Enums\EnrolmentStatus;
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
     *     mean: ?int
     * }
     */
    public function build(array $offeringIds, array $codes, array $enrolled): array
    {
        if ($offeringIds === []) {
            return $this->empty();
        }

        $buckets = $this->released($offeringIds)
            ->selectRaw($this->week().' as bucket, COUNT(*) as released, AVG(grades.total_percent) as mean, MIN(grades.published_at) as first_published')
            ->groupBy('bucket')
            ->orderBy('first_published')
            ->get();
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
            'mean' => $released === 0 ? null : (int) round((float) $overall->mean),
        ];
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

    private function week(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%W', grades.published_at)"
            : 'YEARWEEK(grades.published_at, 3)';
    }

    /**
     * @param  Collection<int, object>  $buckets
     * @return ?array{labels: list<string>, pointLabels: list<string>, values: list<int>}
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
            $values[] = (int) round((float) $bucket->mean);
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
