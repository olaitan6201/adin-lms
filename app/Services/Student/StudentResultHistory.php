<?php

namespace App\Services\Student;

use Illuminate\Support\Str;

/**
 * The learner's released scores gathered by the academic session they were earned in.
 *
 * The session the calendar is running now is left out: the standing band already carries it, and this
 * card is the history behind it. A session whose released grades cannot all be priced reads `—`
 * rather than an average over the part that could.
 *
 * @phpstan-type RecordShape array{
 *     grade: string, policy_id: string, credits: string|null,
 *     session_id: string|null, session: string|null, starts_on: string|null
 * }
 * @phpstan-type ScaleShape array{
 *     points: array<string, string>, span: string|null, pass: string|null,
 *     cohort: string|null, setLabel: string|null, gap: string|null
 * }
 */
final class StudentResultHistory
{
    private const DASH = '—';

    /**
     * @param  list<string>  $gradeIds
     * @param  array<string, RecordShape>  $records
     * @param  ScaleShape  $scale
     * @return list<array{session: string, courses: string, units: string, gpa: string}>
     */
    public function build(array $gradeIds, array $records, array $scale, ?string $current): array
    {
        $sessions = [];

        foreach ($gradeIds as $gradeId) {
            $record = $records[$gradeId] ?? null;

            if ($record === null || $record['session_id'] === null || $record['session_id'] === $current) {
                continue;
            }

            $sessions[$record['session_id']]['label'] ??= $record['session'];
            $sessions[$record['session_id']]['starts'] ??= $record['starts_on'];
            $sessions[$record['session_id']]['grades'][] = $gradeId;
        }

        uasort($sessions, fn (array $older, array $newer): int => strcmp((string) $newer['starts'], (string) $older['starts']));

        $rows = [];
        foreach ($sessions as $session) {
            $grades = $session['grades'];
            $rows[] = [
                'session' => (string) $session['label'],
                'courses' => count($grades).' '.Str::plural('course', count($grades)),
                'units' => $this->units($grades, $records, $scale),
                'gpa' => StudentResultRecords::average($grades, $records, $scale['points']) ?? self::DASH,
            ];
        }

        return $rows;
    }

    /**
     * Credits the learner actually passed in that session. Without a scale to say what a pass is, the
     * string states the released credits instead, which is the figure the rows themselves carry.
     *
     * @param  list<string>  $grades
     * @param  array<string, RecordShape>  $records
     * @param  ScaleShape  $scale
     */
    private function units(array $grades, array $records, array $scale): string
    {
        $priced = $scale['points'] !== [] && $scale['pass'] !== null;
        $wanted = $priced ? StudentResultRecords::passed($grades, $records, $scale['points']) : $grades;
        $credits = StudentResultRecords::credits($wanted, $records);

        if ($credits === null) {
            return self::DASH;
        }

        return $credits.' '.($priced ? 'units earned' : 'units released');
    }
}
