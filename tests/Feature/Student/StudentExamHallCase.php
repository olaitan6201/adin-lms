<?php

namespace Tests\Feature\Student;

use Tests\Support\BuildsExamHall;

/**
 * The shared reading of the exam hall props: the exact key order a row promises, the stems no learner
 * surface may name, and the small probes the hall tests state their findings with.
 */
abstract class StudentExamHallCase extends StudentOverviewCase
{
    use BuildsExamHall;

    /** Every prop the shell shares on all pages, so the hall's own prop can be counted exactly. */
    protected const SHARED = ['branding', 'signedIn', 'portalIdentity', 'workspaceHome', 'academicLinks', 'adminNavigation', 'academicPeriod', 'errors'];

    protected const SIBLINGS = ['overview', 'courses', 'assignments', 'results', 'player', 'lessons', 'downloads'];

    protected const HALL = ['description', 'rows'];

    protected const ROW = ['id', 'title', 'course_code', 'opens_at', 'closes_at', 'attempts', 'state', 'state_label', 'tone', 'attempt_id', 'start_url', 'href'];

    protected const COUNTS = ['max', 'left', 'ordinal'];

    /** No prop key at any depth may even contain one of these stems, however the author names the field. */
    protected const DENY = ['mark', 'score', 'point', 'answer', 'key', 'rubric', 'weight', 'visibility', 'question',
        'grade', 'percent', 'outcome', 'moderation', 'release', 'award', 'total', 'correct', 'feedback', 'solution'];

    /** @return array<string, mixed> */
    protected function hall(): array
    {
        return $this->data(route('student.exams'))['exams'];
    }

    /** @return array<string, mixed> */
    protected function row(string $title): array
    {
        return array_column($this->hall()['rows'], null, 'title')[$title];
    }

    /** @param list<array<string, mixed>> $rows The rows the description is stated over. */
    protected function actionable(array $rows): int
    {
        return count(array_filter($rows, fn (array $row): bool => in_array($row['state'], ['in_progress', 'open'], true)));
    }

    /** Every key name anywhere beneath the props that even mentions a mark, key, count or release stem. */
    protected function denyHits(mixed $node): array
    {
        if (! is_array($node)) {
            return [];
        }

        $hits = array_values(array_filter(array_keys($node), fn ($name): bool => (bool) array_filter(
            self::DENY, fn (string $stem): bool => str_contains(strtolower((string) $name), $stem),
        )));

        foreach ($node as $child) {
            $hits = array_merge($hits, $this->denyHits($child));
        }

        return $hits;
    }
}
