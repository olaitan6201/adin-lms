<?php

namespace App\Services\Student;

use App\Models\User;
use App\Services\Assessment\DeskPoints;

/**
 * The four figures above the score sheet, in the prototype's order: session GPA, units registered,
 * units earned, class position.
 *
 * A tile states its own source or states what is missing. Only the registered credits are always
 * real (they are the courses this learner is on); the other three need the scale pinned to the
 * learner's own published grades, and read `—` rather than an estimate when it is absent.
 *
 * @phpstan-type ScopeShape array{units: string, enrolmentIds: list<string>}
 * @phpstan-type RecordShape array{
 *     grade: string, policy_id: string, credits: string|null,
 *     session_id: string|null, session: string|null, starts_on: string|null
 * }
 * @phpstan-type ScaleShape array{
 *     points: array<string, string>, span: string|null, pass: string|null,
 *     cohort: string|null, setLabel: string|null, gap: string|null
 * }
 */
final class StudentResultStanding
{
    private const DASH = '—';

    public function __construct(
        private readonly StudentResultPosition $position,
        private readonly StudentResultRecords $records,
    ) {}

    /**
     * @param  ScopeShape  $scope
     * @param  list<string>  $gradeIds
     * @param  array<string, RecordShape>  $records
     * @param  ScaleShape  $scale
     * @param  array{year: string, semester: string, session_id: string, position: int}|null  $term
     * @return list<array{label: string, value: string, hint: string}>
     */
    public function build(User $learner, array $scope, array $gradeIds, array $records, array $scale, ?array $term): array
    {
        $session = $term === null
            ? []
            : $this->records->inSession($gradeIds, $records, $term['session_id']);

        return [
            $this->average($session, $records, $scale, $term),
            [
                'label' => 'Units registered',
                'value' => $scope['units'],
                'hint' => 'Across your registered courses',
            ],
            $this->earned($gradeIds, $records, $scale, $scope['units']),
            $this->position->build($learner, $gradeIds, $records, $scale),
        ];
    }

    /**
     * The credit-weighted GPA of the results released in the session the calendar is running.
     *
     * @param  list<string>  $session
     * @param  array<string, RecordShape>  $records
     * @param  ScaleShape  $scale
     * @param  array{year: string, semester: string, session_id: string, position: int}|null  $term
     * @return array{label: string, value: string, hint: string}
     */
    private function average(array $session, array $records, array $scale, ?array $term): array
    {
        $gpa = StudentResultRecords::average($session, $records, $scale['points']);

        if ($gpa === null) {
            return $this->tile('GPA this session', self::DASH, $this->reason($session, $scale, $term));
        }

        if ($scale['span'] === null) {
            return $this->tile('GPA this session', $gpa, 'Credit-weighted for the '.$term['year'].' session');
        }

        $span = DeskPoints::show($scale['span']);

        return $this->tile('GPA this session', $gpa, 'Credit-weighted on the '.$span.'-point scale for '.$term['year']);
    }

    /**
     * Credits carried by the released results whose band is worth points, which is the scale's pass.
     *
     * @param  list<string>  $gradeIds
     * @param  array<string, RecordShape>  $records
     * @param  ScaleShape  $scale
     * @return array{label: string, value: string, hint: string}
     */
    private function earned(array $gradeIds, array $records, array $scale, string $registered): array
    {
        if ($scale['points'] === [] || $scale['pass'] === null) {
            return $this->tile('Units earned', self::DASH, $scale['gap'] ?? StudentResultPoints::GAP_PINS);
        }

        $passed = StudentResultRecords::passed($gradeIds, $records, $scale['points']);
        $earned = StudentResultRecords::credits($passed, $records);

        if ($earned === null) {
            return $this->tile('Units earned', self::DASH, 'A released course carries no credit value');
        }

        $hint = $earned === $registered
            ? 'No outstanding units'
            : 'Band '.$scale['pass'].' and above on your scale';

        return $this->tile('Units earned', $earned, $hint);
    }

    /**
     * Why the session average is not a number, in the words the data supports.
     *
     * @param  list<string>  $session
     * @param  ScaleShape  $scale
     * @param  array{year: string, semester: string, session_id: string, position: int}|null  $term
     */
    private function reason(array $session, array $scale, ?array $term): string
    {
        if ($term === null) {
            return 'No academic session is running in the calendar';
        }

        if ($session === []) {
            return 'No result is released to you for '.$term['year'];
        }

        return $scale['gap'] ?? StudentResultPoints::GAP_PARTIAL;
    }

    /**
     * @return array{label: string, value: string, hint: string}
     */
    private function tile(string $label, string $value, string $hint): array
    {
        return ['label' => $label, 'value' => $value, 'hint' => $hint];
    }
}
