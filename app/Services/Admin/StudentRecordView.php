<?php

namespace App\Services\Admin;

use App\Models\Grade;
use App\Models\Student;
use App\Models\StudentSession;
use App\Services\Assessment\DeskPoints;

/**
 * One learner's record for the people desk drawer and the student history screen:
 * academic sessions, enrolments and their published results only.
 */
final class StudentRecordView
{
    /** @return array{sessions: list<array<string, string>>, records: list<array<string, mixed>>} */
    public function read(Student $student): array
    {
        $enrolments = $student
            ->enrolments()
            ->join('offerings', 'offerings.id', '=', 'enrolments.offering_id')
            ->leftJoin('curriculum_courses', 'curriculum_courses.id', '=', 'offerings.curriculum_course_id')
            ->select(
                'enrolments.id',
                'enrolments.status',
                'offerings.external_offering_id',
                'curriculum_courses.title',
            )
            ->orderBy('offerings.external_offering_id')
            ->toBase()
            ->get();
        $results = Grade::published()->whereIn('enrolment_id', $enrolments->pluck('id'))
            ->orderByDesc('revision')
            ->get(['enrolment_id', 'total_percent', 'grade', 'revision'])
            ->unique('enrolment_id')
            ->keyBy('enrolment_id');
        $sessions = $this->sessions($student);

        return [
            'sessions' => $sessions,
            'records' => $enrolments->map(
                fn (object $entry): array => (array) $entry + [
                    'result' => $this->result($results->get($entry->id)),
                ],
            )->values()->all(),
        ];
    }

    /** @return array{grade: string, total_percent: string}|null */
    private function result(?Grade $grade): ?array
    {
        if ($grade === null) {
            return null;
        }

        return [
            'grade' => $grade->grade,
            'total_percent' => DeskPoints::show((string) $grade->total_percent),
        ];
    }

    /** @return list<array<string, string>> */
    private function sessions(Student $student): array
    {
        return StudentSession::where('student_id', $student->id)
            ->join('programmes', 'programmes.id', '=', 'student_sessions.programme_id')
            ->join('departments', 'departments.id', '=', 'programmes.department_id')
            ->join('faculties', 'faculties.id', '=', 'departments.faculty_id')
            ->join('academic_sessions', 'academic_sessions.id', '=', 'student_sessions.session_id')
            ->join('academic_levels', 'academic_levels.id', '=', 'student_sessions.level_id')
            ->orderByDesc('academic_sessions.starts_on')
            ->toBase()
            ->get([
                'academic_sessions.label as session',
                'programmes.name as programme',
                'departments.name as department',
                'faculties.name as faculty',
                'academic_levels.label as level',
            ])
            ->map(fn (object $row): array => (array) $row)
            ->values()
            ->all();
    }
}
