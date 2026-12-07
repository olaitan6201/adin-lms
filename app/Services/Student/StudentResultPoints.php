<?php

namespace App\Services\Student;

use App\Models\Enrolment;
use App\Models\EntryCohort;
use App\Services\Assessment\AdmissionSets;
use App\Services\Assessment\GradeBands;
use Brick\Math\BigRational;

/**
 * The grade scale the learner's published results were priced against.
 *
 * Points come from the boundary rows pinned to the very policies those grades were computed under
 * (`grades.policy_id`), read through GradeBands so the per-admission-set grouping is honoured exactly
 * as the gradebook honoured it when it assigned the letter. Nothing here invents a scale: a letter the
 * rows do not carry stays out of the map, and StudentResultRecords refuses to average a partial set.
 *
 * @phpstan-type ScaleShape array{
 *     points: array<string, string>, span: string|null, pass: string|null,
 *     cohort: string|null, setLabel: string|null, gap: string|null
 * }
 */
final class StudentResultPoints
{
    public const GAP_PINS = 'No grade scale is pinned to your published results';

    public const GAP_POINTS = 'Your pinned grade scale carries no grade points';

    public const GAP_SET = 'Your admission set is not recorded, so the scale behind your grades cannot be read';

    public const GAP_CLASH = 'Your published results were graded on scales that disagree';

    public const GAP_PARTIAL = 'A published grade is not on the scale your results were graded against';

    public function __construct(
        private readonly GradeBands $bands,
        private readonly AdmissionSets $sets,
    ) {}

    /**
     * The learner's letter => grade-point map, merged across the policies behind their released grades.
     *
     * @param  list<string>  $policyIds
     * @param  list<string>  $enrolmentIds
     * @return ScaleShape
     */
    public function read(array $policyIds, array $enrolmentIds): array
    {
        $set = $this->set($enrolmentIds);
        $points = [];
        $clash = false;
        $grouped = false;
        $listed = false;

        foreach ($policyIds as $policyId) {
            $rows = $this->bands->rows($policyId, $set, true);
            $listed = $listed || $rows !== [];
            $grouped = $grouped || $this->bands->isGrouped($policyId);

            foreach ($rows as $row) {
                $stated = $row['points'];

                if ($stated === null) {
                    continue;
                }
                if (isset($points[$row['grade']]) && $points[$row['grade']] !== $stated) {
                    $clash = true;
                }

                $points[$row['grade']] = $stated;
            }
        }

        return [
            'points' => $points,
            'span' => $this->span($points),
            'pass' => $this->pass($points),
            'cohort' => $set?->id,
            'setLabel' => $set?->label,
            'gap' => $this->gap($clash, $points, $listed, $grouped && $set === null),
        ];
    }

    /**
     * The highest grade point the scale awards, which is the span the prototype's hint states.
     */
    private function span(array $points): ?string
    {
        $span = null;

        foreach ($points as $stated) {
            if ($span === null || BigRational::of($stated)->compareTo(BigRational::of($span)) > 0) {
                $span = $stated;
            }
        }

        return $span;
    }

    /** The weakest band that still carries points, named by the letter the scale itself uses. */
    private function pass(array $points): ?string
    {
        $pass = null;

        foreach ($points as $letter => $stated) {
            if (! BigRational::of($stated)->isPositive()) {
                continue;
            }

            if ($pass === null || BigRational::of($stated)->compareTo(BigRational::of($points[$pass])) < 0) {
                $pass = $letter;
            }
        }

        return $pass;
    }

    private function gap(bool $clash, array $points, bool $listed, bool $unplaced): ?string
    {
        if ($clash) {
            return self::GAP_CLASH;
        }

        if ($points !== []) {
            return null;
        }

        if ($unplaced) {
            return self::GAP_SET;
        }

        return $listed ? self::GAP_POINTS : self::GAP_PINS;
    }

    /**
     * The admission set the learner's own enrolments were placed into. A learner whose enrolments carry
     * several sets is priced by the oldest one; a differing second scale surfaces as a clash.
     *
     * @param  list<string>  $enrolmentIds
     */
    private function set(array $enrolmentIds): ?EntryCohort
    {
        if ($enrolmentIds === []) {
            return null;
        }

        $enrolments = Enrolment::query()
            ->whereIn('id', $enrolmentIds)
            ->orderBy('id')
            ->get(['id', 'student_id']);

        foreach ($this->sets->forEnrolments($enrolments) as $cohort) {
            return $cohort;
        }

        return null;
    }
}
