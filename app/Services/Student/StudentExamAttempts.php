<?php

namespace App\Services\Student;

use Illuminate\Support\Facades\DB;

/**
 * This learner's standing against each paper's attempt cap, and the one sentence the hall may say about it.
 *
 * The hall already reads the numbers StartAttempt enforces; this class keeps the newest sitting per paper
 * and words it, so the register never assembles learner-facing copy out of raw counts.
 */
final class StudentExamAttempts
{
    /**
     * The newest attempt this learner holds on each paper, keyed the way the hall keys its rows.
     *
     * @param  list<string>  $exams
     * @param  array<string, string>  $enrolments
     * @return array<string, object>
     */
    public function newest(array $exams, array $enrolments): array
    {
        $wanted = array_values(array_filter($enrolments));

        if ($exams === [] || $wanted === []) {
            return [];
        }

        $found = DB::table('examination_attempts')
            ->whereIn('exam_id', $exams)
            ->whereIn('enrolment_id', $wanted)
            ->orderByDesc('ordinal')
            ->get(['id', 'exam_id', 'enrolment_id', 'ordinal', 'submitted_at']);
        $newest = [];

        foreach ($found as $attempt) {
            $newest[$attempt->exam_id.'|'.$attempt->enrolment_id] ??= $attempt;
        }

        return $newest;
    }

    /** A paper being sat names the attempt in hand; every other state counts what is still left. */
    public function sentence(bool $sitting, int $max, int $used): string
    {
        if ($sitting) {
            return 'attempt '.$used.' of '.$max;
        }

        return max(0, $max - $used).' of '.$max.' left';
    }
}
