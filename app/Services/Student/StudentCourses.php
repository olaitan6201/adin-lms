<?php

namespace App\Services\Student;

use App\Enums\OfferingDeliveryMode;
use App\Models\User;
use App\Services\Academics\AcademicPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * The learner's course register: every registered published course and where each one still stands.
 */
final class StudentCourses
{
    public function __construct(
        private readonly StudentOverviewCourses $courses,
        private readonly StudentCoursesLessons $lessons,
        private readonly AcademicPeriod $period,
    ) {}

    /**
     * @param  string|null  $courseId  The course the switcher is showing; anything else falls back to the first.
     * @return array<string, mixed> The props, in the order resources/js/types/student/courses.ts declares.
     */
    public function build(User $user, ?string $courseId = null): array
    {
        $scope = $this->courses->build($user);
        $records = $this->records($scope['ids']);
        $next = $this->lessons->next($user, $scope['ids'], $scope['enrolmentIds']);
        $rows = [];

        foreach ($scope['rows'] as $course) {
            $record = $records[$course['id']] ?? null;
            $rows[] = [
                'id' => $course['id'],
                'code' => $course['code'],
                'title' => $course['title'],
                'lecturer' => $this->text($record?->full_name),
                'mode' => OfferingDeliveryMode::tryFrom((string) $record?->delivery_mode)?->label(),
                'progress' => $course['progress'],
                'lessonsCompleted' => $course['lessonsCompleted'],
                'lessonsTotal' => $course['lessonsTotal'],
                'nextLesson' => $next[$course['id']] ?? null,
                'href' => $course['href'],
            ];
        }

        $chosen = $this->chosen($rows, $courseId);

        return [
            'description' => $this->description($rows, $records, $scope['units']),
            'courses' => $rows,
            'checklist' => $chosen === null ? null : $this->lessons->checklist(
                $user,
                $chosen,
                $scope['enrolments'][$chosen['id']] ?? null,
            ),
            'courseOptionsHref' => Route::has('student.courses.options')
                ? route('student.courses.options', [], false)
                : null,
            'downloadsHref' => $this->downloadsHref($user, $scope['ids']),
            'timetableHref' => $this->timetableHref($user),
        ];
    }

    /**
     * A reference the learner no longer holds reads as no choice at all, so the register keeps its first course.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>|null
     */
    private function chosen(array $rows, ?string $courseId): ?array
    {
        if ($courseId !== null) {
            foreach ($rows as $row) {
                if ($row['id'] === $courseId) {
                    return $row;
                }
            }
        }

        return $rows[0] ?? null;
    }

    /**
     * The lead lecturer, delivery mode and academic period of each offering, read in one pass.
     *
     * @param  list<string>  $ids
     * @return array<string, object>
     */
    private function records(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('offerings as o')
            ->leftJoin('lecturers as l', 'l.id', '=', 'o.lead_lecturer_id')
            ->leftJoin('users as u', 'u.id', '=', 'l.user_id')
            ->leftJoin('semesters as t', 't.id', '=', 'o.semester_id')
            ->leftJoin('academic_sessions as s', 's.id', '=', 't.session_id')
            ->whereIn('o.id', $ids)
            ->get(['o.id', 'o.delivery_mode', 'u.full_name', 's.label as session', 't.position'])
            ->keyBy('id')
            ->all();
    }

    /** A blank or absent column reads as nothing rather than an empty label. */
    private function text(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, object>  $records
     */
    private function description(array $rows, array $records, string $units): string
    {
        if ($rows === []) {
            return 'No registered course is published to you yet.';
        }

        $count = count($rows);
        $registered = Str::ucfirst((string) Number::spell($count)).' registered '.Str::plural('course', $count);
        $term = $this->term($records[$rows[0]['id']] ?? null);

        return $registered.$term.', '.$units.' '.Str::plural('unit', $units).' in total.';
    }

    /** The offering's own session and semester, in the words the calendar uses for them. */
    private function term(?object $record): string
    {
        $session = $this->text($record?->session);

        if ($session === null || $record?->position === null) {
            return '';
        }

        return ' for the '.$session.' '.Str::lower($this->period->name((int) $record->position));
    }

    /** A learner has something to take offline only once a released lesson carries a file they may keep. */
    private function downloadsHref(User $user, array $ids): ?string
    {
        if ($ids === [] || ! Route::has('student.downloads')) {
            return null;
        }

        $downloadable = $this->courses->lessons($user, $ids)
            ->join('learning_materials as resource', 'resource.module_id', '=', 'm.id')
            ->where('resource.download_allowed', true)
            ->exists();

        return $downloadable ? route('student.downloads', [], false) : null;
    }

    /** A learner reaches the calendar on their own student record, the way the rail authorises it. */
    private function timetableHref(User $user): ?string
    {
        return $user->student()->exists() && Route::has('insights.calendar')
            ? route('insights.calendar', [], false)
            : null;
    }
}
