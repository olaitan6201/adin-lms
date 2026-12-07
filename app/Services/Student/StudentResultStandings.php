<?php

namespace App\Services\Student;

use App\Services\Insights\ReportRelease;
use Brick\Math\BigRational;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The credit-weighted standing of every learner in a population, read as one aggregate pass.
 *
 * Each peer is priced by the boundary rows pinned to their own policies (`grades.policy_id`), so a
 * class is never ranked through a scale chosen for somebody else. A peer with a released grade that
 * no scale prices, or that no course weights, is left out entirely: a part-priced record is not a
 * standing, and counting one would put an invented rank in front of the learner.
 *
 * The arithmetic is exact. Credits and points arrive as decimal strings and are multiplied and summed
 * with `Brick\Math`; the only rounding happens where a standing is finally printed.
 */
final class StudentResultStandings
{
    /**
     * @param  list<string>  $studentIds  The population to price.
     * @return array<string, BigRational> Student id => credit-weighted standing.
     */
    public function forStudents(array $studentIds): array
    {
        $bands = $this->bands($studentIds);
        $prices = $this->prices($bands);
        $groups = [];

        foreach ($bands as $band) {
            $groups[(string) $band->student_id][] = $band;
        }

        $standings = [];
        foreach ($groups as $student => $rows) {
            $standing = $this->standing($rows, $prices);

            if ($standing !== null) {
                $standings[$student] = $standing;
            }
        }

        return $standings;
    }

    /**
     * One row per student, policy and letter: how many released grades carry it and the credits they
     * are worth. `credited` sits beside `results` so a missing credit value stays visible.
     *
     * @param  list<string>  $studentIds
     * @return list<object>
     */
    private function bands(array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $released = $this->released($studentIds);
        $newest = $released->clone()
            ->selectRaw('max(g.revision) as revision, g.enrolment_id')
            ->groupBy('g.enrolment_id');

        return $released
            ->join('offerings as o', 'o.id', '=', 'e.offering_id')
            ->leftJoin('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->joinSub($newest, 'newest', fn ($join) => $join->on('newest.enrolment_id', '=', 'g.enrolment_id')
                ->on('newest.revision', '=', 'g.revision'))
            ->groupBy('e.student_id', 'g.policy_id', 'g.grade')
            ->get([
                'e.student_id',
                'g.policy_id',
                'g.grade',
                DB::raw('count(*) as results'),
                DB::raw('count(cc.credits) as credited'),
                DB::raw('sum(cc.credits) as credits'),
            ])
            ->all();
    }

    /**
     * The letter each policy prices and the point it gives it. A letter that two cohort groups of the
     * same policy value differently has no single price, so it is dropped rather than guessed.
     *
     * @param  list<object>  $bands
     * @return array<string, array<string, string|null>> Policy id => letter => points.
     */
    private function prices(array $bands): array
    {
        $policyIds = collect($bands)->pluck('policy_id')->unique()->values()->all();

        if ($policyIds === []) {
            return [];
        }

        $rows = DB::table('grade_boundaries')
            ->whereIn('policy_id', $policyIds)
            ->whereNotNull('points')
            ->get(['policy_id', 'grade', 'points']);

        $prices = [];
        foreach ($rows as $row) {
            $known = $prices[$row->policy_id][$row->grade] ?? null;
            $stated = (string) $row->points;

            if ($known !== null && $known !== $stated) {
                $prices[$row->policy_id][$row->grade] = null;

                continue;
            }

            $prices[$row->policy_id][$row->grade] ??= $stated;
        }

        return $prices;
    }

    /**
     * One learner's weighted average, or null when any released letter is unpriced or any course of
     * theirs carries no credit value.
     *
     * @param  list<object>  $rows
     * @param  array<string, array<string, string|null>>  $prices
     */
    private function standing(array $rows, array $prices): ?BigRational
    {
        $weighted = BigRational::zero();
        $credits = BigRational::zero();

        foreach ($rows as $row) {
            $points = $row->policy_id === null || $row->grade === null
                ? null
                : ($prices[$row->policy_id][$row->grade] ?? null);
            $carried = (int) $row->credited === (int) $row->results;

            if ($points === null || ! $carried) {
                return null;
            }

            $value = BigRational::of((string) $row->credits);
            $weighted = $weighted->plus($value->multipliedBy($points));
            $credits = $credits->plus($value);
        }

        return $credits->isZero() ? null : $weighted->dividedBy($credits);
    }

    /** The released revisions of these learners, gated by the one release rule the whole desk shares. */
    private function released(array $studentIds): Builder
    {
        return ReportRelease::grade(
            DB::table('grades as g')
                ->join('enrolments as e', 'e.id', '=', 'g.enrolment_id')
                ->whereIn('e.student_id', $studentIds)
        );
    }
}
