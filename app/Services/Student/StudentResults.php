<?php

namespace App\Services\Student;

use App\Models\User;
use App\Services\Academics\AcademicPeriod;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * The learner's results screen: every grade published to them, the standing those grades add up to,
 * the sessions behind them and the policy arms that produced them.
 *
 * Rows come from StudentGradeInputs, the same read the dashboard card uses, un-limited and with the
 * examination arm; StudentResultRecords then prices the grades it handed back. Nothing unreleased is
 * ever assembled here — a pending result contributes a count and nothing else, and no field carries
 * a figure the database does not hold.
 */
final class StudentResults
{
    public function __construct(
        private readonly StudentOverviewCourses $courses,
        private readonly StudentGradeInputs $grades,
        private readonly AcademicPeriod $period,
        private readonly StudentResultRecords $records,
        private readonly StudentResultPoints $points,
        private readonly StudentResultStanding $standing,
        private readonly StudentResultHistory $history,
        private readonly StudentResultPolicy $policy,
    ) {}

    /** @return array<string, mixed> The props, in the order resources/js/types/student/results.ts declares. */
    public function build(User $user): array
    {
        $scope = $this->courses->record($user);
        $rows = $this->grades->rows($scope);
        $gradeIds = array_column($rows, 'id');
        $records = $this->records->forGrades($gradeIds);
        $policies = $this->records->policies($records);
        $scale = $this->points->read($policies, $scope['enrolmentIds']);
        $term = $this->period->current();
        $released = count($rows);

        return [
            'description' => $this->description($released, $term),
            'tiles' => $this->standing->build($user, $scope, $gradeIds, $records, $scale, $term),
            'released' => $released,
            'pending' => max(0, count($scope['enrolmentIds']) - $released),
            'rows' => $rows,
            'history' => $this->history->build($gradeIds, $records, $scale, $term['session_id'] ?? null),
            'policy' => $this->policy->build($policies),
            'sheet' => $released > 0 ? route('student.results.sheet', [], false) : null,
            'queryHref' => Route::has('community.inbox') ? route('community.inbox', [], false) : null,
        ];
    }

    /**
     * One honest sentence about what has actually been released, in the current academic period.
     *
     * @param  array{year: string, semester: string, session_id: string, position: int}|null  $term
     */
    private function description(int $released, ?array $term): string
    {
        if ($released === 0) {
            return 'No published result has been released to you yet.';
        }

        $word = Str::ucfirst((string) Number::spell($released)).' published '.Str::plural('result', $released);
        $is = $released === 1 ? 'is' : 'are';

        if ($term === null) {
            return $word.' '.$is.' released to you.';
        }

        return $word.' '.$is.' released to you for the '.$term['year'].' '.Str::lower($term['semester']).'.';
    }
}
