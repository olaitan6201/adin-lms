<?php

namespace App\Services\Student;

use App\Models\User;
use App\Services\Academics\AcademicPeriod;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * The learner's results screen: every grade published to them, with the frozen components behind it.
 *
 * Rows come from StudentGradeInputs, the same read the dashboard card uses, un-limited and with
 * the examination arm. Nothing unreleased is ever assembled here, and nothing unbacked (GPA,
 * units earned, class position) has a field.
 */
final class StudentResults
{
    public function __construct(
        private readonly StudentOverviewCourses $courses,
        private readonly StudentGradeInputs $grades,
        private readonly AcademicPeriod $period,
    ) {}

    /** @return array<string, mixed> The props, in the order resources/js/types/student/results.ts declares. */
    public function build(User $user): array
    {
        $scope = $this->courses->build($user);
        $rows = $this->grades->rows($scope);

        return [
            'description' => $this->description(count($rows)),
            'units' => $scope['units'],
            'rows' => $rows,
            'queryHref' => route('community.inbox', [], false),
        ];
    }

    /**
     * One honest sentence about what has actually been released, in the current academic period.
     */
    private function description(int $released): string
    {
        if ($released === 0) {
            return 'No published result has been released to you yet.';
        }

        $word = Str::ucfirst((string) Number::spell($released)).' published '.Str::plural('result', $released);
        $is = $released === 1 ? 'is' : 'are';
        $term = $this->term();

        return $word.' '.$is.' released to you'.$term.'.';
    }

    /** The currently running session and semester, in the words the calendar uses for them. */
    private function term(): string
    {
        $current = $this->period->current();

        if ($current === null) {
            return '';
        }

        return ' for the '.$current['year'].' '.Str::lower($current['semester']);
    }
}
