<?php

namespace App\Services\Insights;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * Month-end series for the overview cards. Every point is read from the scoped
 * offerings, so an empty term renders a flat series instead of fabricated history.
 */
final class AdminOverviewTrends
{
    /** @return array{labels: list<string>, enrolment: list<int>, delivery: list<int>, lecturers: list<int>, material: list<int>} */
    public function series(Builder $offerings, ?string $startsOn): array
    {
        $base = Carbon::parse($startsOn ?? now('UTC')->startOfMonth())->startOfMonth();
        $labels = array_map(
            fn (int $offset): string => $base->copy()->addMonths($offset)->format('M'),
            range(0, 11),
        );
        $enrolment = $this->cumulative($this->studentStarts(clone $offerings), $base);
        $delivery = $this->cumulative($this->offeringStarts(clone $offerings), $base);
        $lecturers = $this->cumulative($this->lecturerStarts(clone $offerings), $base);

        return [
            'labels' => $labels,
            'enrolment' => $enrolment,
            'delivery' => $delivery,
            'lecturers' => $lecturers,
            'material' => $this->material($offerings, $base),
        ];
    }

    /** @return list<Carbon> */
    private function studentStarts(Builder $offerings): array
    {
        return $offerings
            ->reorder()
            ->join('enrolments as e', 'e.offering_id', '=', 'o.id')
            ->where('e.status', EnrolmentStatus::Registered)
            ->groupBy('e.student_id')
            ->select('e.student_id')
            ->selectRaw('min(coalesce(e.enrolled_at, e.created_at)) as first_at')
            ->pluck('first_at')
            ->filter()
            ->map(fn (string $at): Carbon => Carbon::parse($at, 'UTC'))
            ->all();
    }

    /** @return list<Carbon> */
    private function offeringStarts(Builder $offerings): array
    {
        return $offerings
            ->where('o.status', OfferingStatus::Published)
            ->whereNotNull('o.approved_at')
            ->select('o.approved_at')
            ->pluck('approved_at')
            ->map(fn (string $at): Carbon => Carbon::parse($at, 'UTC'))
            ->all();
    }

    /** @return list<Carbon> */
    private function lecturerStarts(Builder $offerings): array
    {
        return $offerings
            ->reorder()
            ->where('o.status', OfferingStatus::Published)
            ->join('teaching_allocations as ta', 'ta.offering_id', '=', 'o.id')
            ->groupBy('ta.lecturer_id')
            ->select('ta.lecturer_id')
            ->selectRaw('min(ta.created_at) as first_at')
            ->pluck('first_at')
            ->filter()
            ->map(fn (string $at): Carbon => Carbon::parse($at, 'UTC'))
            ->all();
    }

    /** @return list<int> */
    private function material(Builder $offerings, Carbon $base): array
    {
        $modules = $offerings
            ->where('o.status', OfferingStatus::Published)
            ->join('modules as m', 'm.offering_id', '=', 'o.id')
            ->select('m.id')
            ->selectRaw('(select min(lp.completed_at) from lesson_progress lp where lp.module_id = m.id and lp.completed_at is not null) as first_at')
            ->get();

        if ($modules->isEmpty()) {
            return [];
        }

        $counts = array_fill(0, 12, 0);
        foreach ($modules as $module) {
            if ($module->first_at === null) {
                continue;
            }
            $index = $this->index(Carbon::parse($module->first_at, 'UTC'), $base);
            if ($index >= 0 && $index < 12) {
                $counts[$index]++;
            }
        }

        $covered = 0;

        return array_map(function (int $count) use (&$covered, $modules): int {
            $covered += $count;

            return (int) round(100 * $covered / $modules->count());
        }, $counts);
    }

    /**
     * @param  list<Carbon>  $moments
     * @return list<int>
     */
    private function cumulative(array $moments, Carbon $base): array
    {
        $counts = array_fill(0, 12, 0);
        foreach ($moments as $moment) {
            $index = $this->index($moment, $base);
            if ($index >= 0 && $index < 12) {
                $counts[$index]++;
            }
        }

        $running = 0;

        return array_map(function (int $count) use (&$running): int {
            $running += $count;

            return $running;
        }, $counts);
    }

    private function index(Carbon $moment, Carbon $base): int
    {
        return ($moment->year - $base->year) * 12 + ($moment->month - $base->month);
    }
}
