<?php

namespace App\Services\Insights;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Month-end series for the overview cards. Enrolment, lecturers and material use
 * the current month and the six before it; course delivery keeps the prototype's
 * twelve bars, ending on the current month. Every point is read from the scoped
 * offerings, so an empty window renders a flat series instead of fabricated history.
 */
final class AdminOverviewTrends
{
    private const MONTHS_BACK = 6;

    private const DELIVERY_MONTHS_BACK = 11;

    /** @return array{labels: list<string>, periods: list<string>, delivery_labels: list<string>, delivery_periods: list<string>, enrolment: list<int>, delivery: list<int>, lecturers: list<int>, material: list<int>} */
    public function series(Builder $offerings): array
    {
        $base = now('UTC')->startOfMonth()->subMonths(self::MONTHS_BACK);
        $months = $this->months($base, self::MONTHS_BACK);
        $deliveryBase = now('UTC')->startOfMonth()->subMonths(self::DELIVERY_MONTHS_BACK);
        $deliveryMonths = $this->months($deliveryBase, self::DELIVERY_MONTHS_BACK);
        $delivery = $this->cumulative(
            $this->offeringStarts(clone $offerings),
            $deliveryBase,
            self::DELIVERY_MONTHS_BACK,
        );

        return [
            'labels' => array_map(fn (Carbon $month): string => $month->format('M'), $months),
            'periods' => array_map(fn (Carbon $month): string => $month->format('Y-m'), $months),
            'delivery_labels' => array_map(fn (Carbon $month): string => $month->format('M'), $deliveryMonths),
            'delivery_periods' => array_map(fn (Carbon $month): string => $month->format('Y-m'), $deliveryMonths),
            'enrolment' => $this->cumulative($this->studentStarts(clone $offerings), $base, self::MONTHS_BACK),
            'delivery' => $delivery,
            'lecturers' => $this->cumulative($this->lecturerStarts(clone $offerings), $base, self::MONTHS_BACK),
            'material' => $this->material($offerings, $base),
        ];
    }

    /** @return list<Carbon> */
    private function months(Carbon $base, int $monthsBack): array
    {
        return array_map(
            fn (int $offset): Carbon => $base->copy()->addMonths($offset),
            range(0, $monthsBack),
        );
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
        // Aggregated once and joined: correlating min() per module re-reads the progress ledger for every
        // published module on the landing page, and module_id is the non-leading column of the only index
        // lesson_progress carries, so each of those reads scans the whole ledger.
        $opened = DB::table('lesson_progress')
            ->whereNotNull('completed_at')
            ->selectRaw('module_id, min(completed_at) as first_at')
            ->groupBy('module_id');

        $modules = $offerings
            ->where('o.status', OfferingStatus::Published)
            ->join('modules as m', 'm.offering_id', '=', 'o.id')
            ->leftJoinSub($opened, 'opened', function (JoinClause $join): void {
                $join->on('opened.module_id', '=', 'm.id');
            })
            ->select('m.id', 'opened.first_at')
            ->get();

        if ($modules->isEmpty()) {
            return [];
        }

        $counts = array_fill(0, self::MONTHS_BACK + 1, 0);
        foreach ($modules as $module) {
            if ($module->first_at === null) {
                continue;
            }
            $index = $this->index(Carbon::parse($module->first_at, 'UTC'), $base);
            if ($index <= self::MONTHS_BACK) {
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
    private function cumulative(array $moments, Carbon $base, int $monthsBack): array
    {
        $counts = array_fill(0, $monthsBack + 1, 0);
        foreach ($moments as $moment) {
            $index = $this->index($moment, $base);
            if ($index <= $monthsBack) {
                $counts[$index]++;
            }
        }

        $running = 0;

        return array_map(function (int $count) use (&$running): int {
            $running += $count;

            return $running;
        }, $counts);
    }

    /**
     * The month this record first belonged to, clamped into the window: a record older than the oldest month
     * end printed was already counted at that month end, so the last point always reaches the headline card.
     */
    private function index(Carbon $moment, Carbon $base): int
    {
        return max(0, ($moment->year - $base->year) * 12 + ($moment->month - $base->month));
    }
}
