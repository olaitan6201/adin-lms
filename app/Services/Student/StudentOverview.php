<?php

namespace App\Services\Student;

use App\Models\User;
use App\Services\Academics\AcademicPeriod;
use Illuminate\Support\Str;

/**
 * The student dashboard payload: what is due, what is next, what has been released.
 */
final class StudentOverview
{
    public function __construct(
        private readonly StudentOverviewCourses $courses,
        private readonly StudentOverviewTiles $tiles,
        private readonly StudentOverviewAttendance $attendance,
        private readonly StudentOverviewAgenda $agenda,
        private readonly StudentOverviewPending $pending,
        private readonly StudentOverviewStudy $study,
        private readonly StudentOverviewResults $results,
        private readonly StudentOverviewNotices $notices,
        private readonly AcademicPeriod $period,
    ) {}

    /** @return array<string, mixed> */
    public function build(User $user): array
    {
        $courses = $this->courses->build($user);
        $pending = $this->pending->build($courses);
        $study = $this->study->build($user, $courses);
        $attendance = $this->attendance->build($user, $courses['ids']);
        $span = $this->span($this->period->current());
        $horizon = $this->agenda->horizon();

        return [
            'greeting' => $this->greeting($user),
            'description' => $this->description(count($courses['rows']), $pending['count'], $pending['note'], $span),
            'resume' => $study['resume'],
            'downloadsHref' => $study['downloadable'] ? route('student.downloads', [], false) : null,
            'tiles' => $this->tiles->build(
                courses: count($courses['rows']),
                units: $courses['units'],
                lessons: $courses['completed'],
                lessonsThisWeek: $courses['thisWeek'],
                pending: $pending['count'],
                pendingNote: $pending['note'],
                attendance: $attendance['rate'],
                attendanceChange: $attendance['change'],
                attendanceTone: $attendance['changeTone'],
                attendanceNote: $attendance['changeLabel'],
            ),
            'study' => $study['study'],
            'upcoming' => $this->agenda->build($user, $courses),
            'upcomingSubtitle' => 'Deadlines and sessions in '.$horizon,
            'upcomingHorizon' => $horizon,
            'courses' => $courses['rows'],
            'coursesSubtitle' => $this->coursesSubtitle(count($courses['rows']), $span),
            'coursesHref' => $courses['rows'] === [] ? null : route('student.courses', [], false),
            'pending' => $pending['rows'],
            'pendingCount' => $pending['count'],
            'results' => $this->results->build($courses),
            'notices' => $this->notices->build($courses),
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

    /**
     * The period the counts belong to, named from the calendar rather than from the wall clock. A school
     * with no academic session on file gets no period clause instead of an unverified "this semester".
     *
     * @param  array{year: string, semester: string}|null  $term
     */
    private function span(?array $term): string
    {
        if ($term === null) {
            return '';
        }

        return ' for the '.$term['year'].' '.Str::lower($term['semester']);
    }

    private function coursesSubtitle(int $courses, string $span): string
    {
        return $courses.' registered '.Str::plural('course', $courses).$span;
    }

    private function description(int $courses, int $pending, string $note, string $span): string
    {
        if ($courses === 0) {
            return 'No registered course is published to you yet.';
        }

        $running = $courses.' registered '.Str::plural('course', $courses)
            .($courses === 1 ? ' is' : ' are').' running'.$span.'.';

        if ($pending === 0) {
            return $running.' No assignment is waiting for you.';
        }

        return $running.' '.$pending.' '.Str::plural('assignment', $pending).' outstanding, '.$note.'.';
    }
}
