<?php

namespace App\Services\Student;

/**
 * Published grade rows only, split into the continuous-assessment and mid-term columns the page shows.
 *
 * The released read and the frozen-input grouping live in StudentGradeInputs, shared with the
 * results screen; this class only formats the dashboard card, which has no examination column.
 *
 * @phpstan-type ScopeShape array{
 *     codes: array<string, string>, enrolments: array<string, string>,
 *     enrolmentIds: list<string>, titles: array<string, string>
 * }
 */
final class StudentOverviewResults
{
    private const SHOW = 6;

    public function __construct(private readonly StudentGradeInputs $grades) {}

    /**
     * @param  ScopeShape  $courses
     * @return list<array<string, mixed>>
     */
    public function build(array $courses): array
    {
        return array_map(
            fn (array $row): array => [
                'id' => $row['id'],
                'code' => $row['code'],
                'title' => $row['title'],
                'ca' => $row['ca'],
                'mid' => $row['mid'],
                'total' => $row['total'],
                'grade' => $row['grade'],
            ],
            $this->grades->rows($courses, self::SHOW),
        );
    }
}
