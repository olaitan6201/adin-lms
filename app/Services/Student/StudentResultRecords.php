<?php

namespace App\Services\Student;

use App\Services\Assessment\DeskPoints;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * The calendar and the credit weight behind each grade the shared released read has already chosen.
 *
 * `StudentGradeInputs::rows()` alone decides which grades are published; this class decorates the
 * `grades.id` values that service handed over, so no second read can widen what the learner sees.
 * A released grade with no offering, no credits or no academic session keeps nulls rather than a
 * guess, and every consumer treats a null as "this figure has no source".
 *
 * The averaging helpers below price those records with a letter => points map. Every sum is exact:
 * credits and points are decimal strings held by the database, combined with `Brick\Math` and only
 * rounded once at the moment a figure is shown.
 *
 * @phpstan-type RecordShape array{
 *     grade: string, policy_id: string, credits: string|null,
 *     session_id: string|null, session: string|null, starts_on: string|null
 * }
 */
final class StudentResultRecords
{
    /**
     * @param  list<string>  $gradeIds  The grades.id values StudentGradeInputs released.
     * @return array<string, RecordShape> Keyed by grades.id.
     */
    public function forGrades(array $gradeIds): array
    {
        if ($gradeIds === []) {
            return [];
        }

        $found = DB::table('grades as g')
            ->join('enrolments as e', 'e.id', '=', 'g.enrolment_id')
            ->join('offerings as o', 'o.id', '=', 'e.offering_id')
            ->leftJoin('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->leftJoin('semesters as t', 't.id', '=', 'o.semester_id')
            ->leftJoin('academic_sessions as s', 's.id', '=', 't.session_id')
            ->whereIn('g.id', $gradeIds)
            ->get([
                'g.id',
                'g.grade',
                'g.policy_id',
                'cc.credits',
                's.id as session_id',
                's.label as session',
                's.starts_on',
            ]);

        $records = [];
        foreach ($found as $row) {
            $records[$row->id] = [
                'grade' => (string) $row->grade,
                'policy_id' => (string) $row->policy_id,
                'credits' => $row->credits === null ? null : (string) $row->credits,
                'session_id' => $row->session_id === null ? null : (string) $row->session_id,
                'session' => $row->session === null ? null : (string) $row->session,
                'starts_on' => $row->starts_on === null ? null : (string) $row->starts_on,
            ];
        }

        return $records;
    }

    /**
     * The distinct grading policies those released grades were computed under.
     *
     * @param  array<string, RecordShape>  $records
     * @return list<string>
     */
    public function policies(array $records): array
    {
        $policies = array_values(array_unique(array_column($records, 'policy_id')));

        return array_values(array_filter($policies, fn (string $policy): bool => $policy !== ''));
    }

    /**
     * The released grades that fall inside one academic session.
     *
     * @param  list<string>  $gradeIds
     * @param  array<string, RecordShape>  $records
     * @return list<string>
     */
    public function inSession(array $gradeIds, array $records, string $session): array
    {
        return array_values(array_filter(
            $gradeIds,
            fn (string $gradeId): bool => ($records[$gradeId]['session_id'] ?? null) === $session,
        ));
    }

    /**
     * The exact credit-weighted average of these records, kept as a rational so ranks never compare
     * rounded figures. A record with no price or no credit value leaves the whole set unpriced.
     *
     * @param  list<string>  $gradeIds
     * @param  array<string, RecordShape>  $records
     * @param  array<string, string>  $points  Letter => grade point.
     */
    public static function ratio(array $gradeIds, array $records, array $points): ?BigRational
    {
        $weighted = BigRational::zero();
        $credits = BigRational::zero();

        foreach ($gradeIds as $gradeId) {
            $record = $records[$gradeId] ?? null;
            $letter = $record === null ? null : ($points[$record['grade']] ?? null);
            $credit = $record === null || $record['credits'] === null ? null : BigRational::of($record['credits']);

            if ($letter === null || $credit === null) {
                return null;
            }

            $weighted = $weighted->plus($credit->multipliedBy($letter));
            $credits = $credits->plus($credit);
        }

        return $gradeIds === [] || $credits->isZero() ? null : $weighted->dividedBy($credits);
    }

    /**
     * @param  list<string>  $gradeIds
     * @param  array<string, RecordShape>  $records
     * @param  array<string, string>  $points
     */
    public static function average(array $gradeIds, array $records, array $points): ?string
    {
        $ratio = self::ratio($gradeIds, $records, $points);

        return $ratio === null ? null : self::shown($ratio);
    }

    /**
     * The records whose band is worth points, which is the scale's own pass notion.
     *
     * @param  list<string>  $gradeIds
     * @param  array<string, RecordShape>  $records
     * @param  array<string, string>  $points
     * @return list<string>
     */
    public static function passed(array $gradeIds, array $records, array $points): array
    {
        $passed = [];

        foreach ($gradeIds as $gradeId) {
            $letter = isset($records[$gradeId]) ? ($points[$records[$gradeId]['grade']] ?? null) : null;

            if ($letter !== null && BigRational::of($letter)->isPositive()) {
                $passed[] = $gradeId;
            }
        }

        return $passed;
    }

    /**
     * The credits these records are worth, or null when any course carries no credit figure.
     *
     * @param  list<string>  $gradeIds
     * @param  array<string, RecordShape>  $records
     */
    public static function credits(array $gradeIds, array $records): ?string
    {
        $total = BigRational::zero();

        foreach ($gradeIds as $gradeId) {
            $credit = $records[$gradeId]['credits'] ?? null;

            if ($credit === null) {
                return null;
            }

            $total = $total->plus(BigRational::of($credit));
        }

        return self::shown($total);
    }

    /** Two decimals of exactness, then the padding the desk never prints. */
    private static function shown(BigRational $value): string
    {
        return DeskPoints::show((string) $value->toScale(2, RoundingMode::HalfUp));
    }
}
