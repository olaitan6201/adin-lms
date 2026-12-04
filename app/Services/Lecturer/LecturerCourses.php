<?php

namespace App\Services\Lecturer;

use App\Models\User;
use Illuminate\Support\Str;

final class LecturerCourses
{
    public function __construct(
        private readonly LecturerOverviewCourses $courses,
        private readonly LecturerCoursesWorkload $workload,
        private readonly LecturerCoursesPreparation $preparation,
        private readonly LecturerCoursesStudents $students,
    ) {}

    /** @return array<string, mixed> */
    public function build(User $user): array
    {
        $courses = $this->courses->build($user);
        $count = count($courses['rows']);
        $studentsTotal = (int) array_sum($courses['enrolled']);
        $preparation = $this->preparation->build($courses['ids'], $courses['codes']);

        return [
            'description' => $count === 0
                ? 'No courses are allocated to you this semester.'
                : 'Courses allocated to you this semester. Only allocations made to you by your institution appear here.',
            'semester' => $courses['semester'],
            'links' => ['workload' => route('workload.index', [], false)],
            'routes' => [
                'request' => route('lecturer.allocations.store', [], false),
                'offerings' => route('lecturer.allocations.offerings', [], false),
            ],
            'counts' => ['courses' => $count, 'students' => $studentsTotal],
            'courseBadge' => $this->badge($count, 'course'),
            'studentBadge' => $this->badge($studentsTotal, 'student'),
            'progressBasis' => 'Learner progress is the share of registered students marked complete for the course.',
            'courses' => array_map(
                fn (array $row): array => $row + [
                    'classroomHref' => route('lecturer.classroom', $row['id'], false),
                    'assignmentsHref' => route('lecturer.courses.assignments.index', $row['id'], false),
                ],
                $courses['rows'],
            ),
            'workload' => $this->workload->build($courses['ids'], $studentsTotal),
            'preparation' => $preparation['items'],
            'preparationOverflow' => $preparation['overflow'],
            'students' => $this->students->build($courses['ids'], $studentsTotal),
        ];
    }

    private function badge(int $count, string $noun): string
    {
        return $count === 0 ? '' : $count.' '.Str::plural($noun, $count);
    }
}
