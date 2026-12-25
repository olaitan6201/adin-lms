<?php

namespace Tests\Feature\Insights;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The month-end series behind the administration landing's headline cards. A learner, class or lecturer enters a
 * series at the month its own first record falls in and stays counted for every later month end, which is what
 * lets the lines be read as "how many had there been by then" rather than as activity per month.
 *
 * Composed with AdminCardTotals, which supplies the session scope every read here runs inside.
 */
trait AdminCardSeries
{
    use DepartmentalQueries;

    /**
     * The month-end series behind the enrolment, delivery and spark cards.
     *
     * @return array<string, list<string>|list<int>>
     */
    private function adminSeries(string $session): array
    {
        $short = $this->window(6);
        $long = $this->window(11);
        $approvals = $this->approvalMoments($session);
        $delivery = $this->cumulative($approvals, $long);

        return [
            'labels' => $this->labels($short),
            'periods' => $this->periods($short),
            'values' => $this->cumulative($this->firstEnrolments($session), $short),
            'delivery_labels' => $this->labels($long),
            'delivery_periods' => $this->periods($long),
            'delivery' => $delivery,
            'lecturers' => $this->cumulative($this->allocationStarts($session), $short),
            'material' => $this->coverage($session, $short),
            'live' => (int) end($delivery),
        ];
    }

    /** @return list<Carbon> when each learner seated on this session first registered */
    private function firstEnrolments(string $session): array
    {
        return $this->moments($this->sessionScope($session)->reorder()
            ->join('enrolments as e', 'e.offering_id', '=', 'o.id')
            ->where('e.status', EnrolmentStatus::Registered->value)
            ->groupBy('e.student_id')->selectRaw('min(coalesce(e.enrolled_at, e.created_at)) as at')->get());
    }

    /** @return list<Carbon> when each published class of this session was approved */
    private function approvalMoments(string $session): array
    {
        return $this->moments($this->sessionScope($session)->reorder()
            ->where('o.status', OfferingStatus::Published->value)
            ->whereNotNull('o.approved_at')->selectRaw('o.approved_at as at')->get());
    }

    /** @return list<Carbon> when each lecturer first took a published class of this session */
    private function allocationStarts(string $session): array
    {
        return $this->moments($this->sessionScope($session)->reorder()
            ->where('o.status', OfferingStatus::Published->value)
            ->join('teaching_allocations as ta', 'ta.offering_id', '=', 'o.id')
            ->groupBy('ta.lecturer_id')->selectRaw('min(ta.created_at) as at')->get());
    }

    /** @return Collection<int, object> every lesson of a session's published classes with the moment it was first finished */
    private function lessonFirsts(string $session): Collection
    {
        return $this->sessionScope($session)->where('o.status', OfferingStatus::Published->value)
            ->join('modules as m', 'm.offering_id', '=', 'o.id')
            ->leftJoin('lesson_progress as lp', 'lp.module_id', '=', 'm.id')
            ->groupBy('m.id')->selectRaw('min(lp.completed_at) as at')->get();
    }

    /** @param list<Carbon> $months @return list<int> how much of the lesson library each month end had been finished */
    private function coverage(string $session, array $months): array
    {
        $lessons = $this->lessonFirsts($session);

        if ($lessons->isEmpty()) {
            return [];
        }

        $counts = $this->buckets($lessons->whereNotNull('at')->pluck('at')->map(
            fn (string $at): Carbon => Carbon::parse($at, 'UTC'),
        )->all(), $months);
        $finished = 0;

        return array_map(function (int $count) use ($lessons, &$finished): int {
            $finished += $count;

            return (int) round(100 * $finished / $lessons->count());
        }, $counts);
    }

    /** @param int $back how many months before this one the window reaches @return list<Carbon> the month starts the series prints */
    private function window(int $back): array
    {
        $base = now('UTC')->startOfMonth()->subMonthsNoOverflow($back);

        return array_map(fn (int $step): Carbon => $base->copy()->addMonthsNoOverflow($step), range(0, $back));
    }

    /** @param list<Carbon> $moments @param list<Carbon> $months @return list<int> */
    private function cumulative(array $moments, array $months): array
    {
        return $this->running($this->buckets($moments, $months));
    }

    /** @param list<Carbon> $moments @param list<Carbon> $months @return list<int> */
    private function buckets(array $moments, array $months): array
    {
        $counts = array_fill(0, count($months), 0);

        foreach ($moments as $moment) {
            $index = max(0, $this->monthIndex($moment, $months[0]));

            if ($index < count($counts)) {
                $counts[$index]++;
            }
        }

        return $counts;
    }

    /** @param list<int> $counts @return list<int> */
    private function running(array $counts): array
    {
        $total = 0;

        return array_map(function (int $count) use (&$total): int {
            $total += $count;

            return $total;
        }, $counts);
    }

    /** A record older than the window was already counted when the first month end the series prints fell. */
    private function monthIndex(Carbon $moment, Carbon $base): int
    {
        return ($moment->year - $base->year) * 12 + ($moment->month - $base->month);
    }

    /** @param list<Carbon> $months @return list<string> */
    private function labels(array $months): array
    {
        return array_map(fn (Carbon $month): string => $month->format('M'), $months);
    }

    /** @param list<Carbon> $months @return list<string> */
    private function periods(array $months): array
    {
        return array_map(fn (Carbon $month): string => $month->format('Y-m'), $months);
    }

    /** @param Collection<int, object> $rows @return list<Carbon> */
    private function moments(Collection $rows): array
    {
        return $rows->pluck('at')->filter()
            ->map(fn (string $at): Carbon => Carbon::parse($at, 'UTC'))->values()->all();
    }
}
