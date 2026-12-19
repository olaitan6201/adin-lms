<?php

namespace App\Services\Lecturer;

use App\Models\User;
use Illuminate\Support\Str;

final class LecturerOverview
{
    public function __construct(
        private readonly LecturerOverviewCourses $courses,
        private readonly LecturerOverviewMarking $marking,
        private readonly LecturerOverviewSchedule $schedule,
        private readonly LecturerOverviewPerformance $performance,
        private readonly LecturerOverviewTiles $tiles,
    ) {}

    /** @return array<string, mixed> */
    public function build(User $user): array
    {
        $courses = $this->courses->build($user);
        $marking = $this->marking->build($courses['ids']);
        $schedule = $this->schedule->build($courses['ids'], $courses['codes'], $courses['enrolled']);
        $performance = $this->performance->build($courses['ids'], $courses['codes'], $courses['enrolled']);
        $series = $performance['series'];
        $rows = array_map(
            fn (array $row): array => $row + [
                'learningHref' => route('learning.index', $row['id'], false),
                'assessmentHref' => route('lecturer.courses.assignments.index', $row['id'], false),
            ],
            $courses['rows'],
        );

        return [
            'greeting' => $this->greeting($user),
            'description' => $this->description(count($courses['rows']), $marking['awaiting']),
            'semester' => $courses['semester'],
            'links' => [
                'courses' => route('lecturer.courses', [], false),
                'calendar' => route('insights.calendar', [], false),
            ],
            'tiles' => $this->tiles->build(
                allocationCount: count($courses['rows']),
                studentsTotal: array_sum($courses['enrolled']),
                awaiting: $marking['awaiting'],
                markingNew: $marking['new'],
                liveThisWeek: $schedule['liveThisWeek'],
                recordings: $schedule['recordings'],
                mean: $performance['mean'],
                singleCode: count($courses['rows']) === 1 ? $courses['rows'][0]['code'] : null,
                spark: $this->spark($series),
            ),
            'courses' => $rows,
            'upcoming' => $schedule['upcoming'],
            'marking' => $marking['rows'],
            'markingNew' => $marking['new'],
            'performance' => [
                'subtitle' => $performance['subtitle'],
                'series' => $series,
                'rates' => $performance['rates'],
                'basis' => $performance['basis'],
            ],
        ];
    }

    private function greeting(User $user): string
    {
        $name = trim((string) $user->full_name);
        if ($name === '') {
            return 'Welcome back';
        }

        $hour = (int) now(config('app.timezone'))->format('G');
        $part = match (true) {
            $hour < 12 => 'morning',
            $hour < 17 => 'afternoon',
            default => 'evening',
        };

        return "Good {$part}, {$name}";
    }

    private function description(int $allocations, int $awaiting): string
    {
        if ($allocations === 0) {
            return 'No teaching allocations are recorded for you this semester.';
        }

        $courses = $allocations.' '.Str::plural('course', $allocations).($allocations === 1 ? ' is' : ' are').' running this semester.';
        $queue = $awaiting === 0
            ? 'No submissions are waiting for a mark.'
            : $awaiting.' '.Str::plural('submission', $awaiting).($awaiting === 1 ? ' is' : ' are').' waiting for a mark.';

        return $courses.' '.$queue;
    }

    /** @param ?array{values: list<float>} $series @return ?array{values: list<float>, label: string} */
    private function spark(?array $series): ?array
    {
        if ($series === null || count($series['values']) < 2) {
            return null;
        }

        return ['values' => array_slice($series['values'], -6), 'label' => 'Weekly mean score'];
    }
}
