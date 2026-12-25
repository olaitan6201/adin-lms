<?php

namespace Tests\Feature\Insights;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * An independent read of the departmental campus: the same figures the reports publish, counted straight from
 * the tables the fixture wrote. Nothing here calls a reporting service, so a test that compares the two cannot
 * pass because both sides share a mistake in the report code.
 */
trait DepartmentalQueries
{
    use CampusHandles;

    /**
     * Every aggregate activity figure, counted from the campus tables rather than typed.
     *
     * @return array<string, int>
     */
    private function figures(?string $faculty): array
    {
        $today = now()->toDateString();
        $published = $this->scope($faculty)->where('o.status', OfferingStatus::Published->value);

        return [
            'Courses' => $this->scope($faculty)->count(),
            'Published courses' => $published->count(),
            'Active lecturers' => DB::table('teaching_allocations as ta')->join('lecturers as l', 'l.id', '=', 'ta.lecturer_id')
                ->join('users as u', 'u.id', '=', 'l.user_id')->where('u.status', 'active')
                ->whereIn('ta.offering_id', $this->scope($faculty)->select('o.id'))->distinct()->count('l.id'),
            'Active academic sessions' => $this->scope($faculty)->where('s.starts_on', '<=', $today)
                ->where('s.ends_on', '>=', $today)->distinct()->count('s.id'),
            'Participating departments' => $this->scope($faculty)->distinct()->count('d.code'),
            'Offerings awaiting approval' => $this->scope($faculty)->where('o.status', OfferingStatus::Draft->value)
                ->whereNull('o.approved_at')->count(),
        ] + $this->learnerFigures($faculty) + $this->assessmentFigures($faculty);
    }

    /**
     * @return array<string, int>
     */
    private function learnerFigures(?string $faculty): array
    {
        return [
            'Registered students' => $this->roster($faculty)->distinct()->count('e.student_id'),
            'Registrations' => $this->roster($faculty)->count(),
            'Completed registrations' => $this->roster($faculty)->whereNotNull('e.completed_at')->count(),
            'Engaged registrations' => $this->visits($faculty)->distinct()->count('e.id'),
            'Lessons visited' => $this->visits($faculty)->count(),
            'Completed lessons' => $this->visits($faculty)->whereNotNull('lp.completed_at')->count(),
            'Attendance records' => $this->roster($faculty)->join('attendance as a', 'a.user_id', '=', 'u.id')
                ->join('classes as cl', 'cl.id', '=', 'a.class_id')->whereColumn('cl.offering_id', '=', 'e.offering_id')->count(),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function assessmentFigures(?string $faculty): array
    {
        $released = fn (Builder $query): Builder => $query->whereNotNull('g.approved_by')
            ->whereNotNull('g.approved_at')->where('g.moderation_status', 'approved')->where('g.published_at', '<=', now());

        return [
            'Submissions' => $this->roster($faculty)->join('submission_recipients as r', 'r.enrolment_id', '=', 'e.id')
                ->join('submission_versions as v', 'v.id', '=', 'r.version_id')->join('submissions as sub', 'sub.id', '=', 'v.submission_id')
                ->join('assignments as a', 'a.id', '=', 'sub.assignment_id')->join('assessment_items as i', 'i.id', '=', 'a.item_id')
                ->join('gradebooks as b', 'b.id', '=', 'i.gradebook_id')->whereColumn('b.offering_id', '=', 'e.offering_id')->count(),
            'Exam attempts' => $this->roster($faculty)->join('examination_attempts as ea', 'ea.enrolment_id', '=', 'e.id')
                ->join('examinations as x', 'x.id', '=', 'ea.exam_id')->join('assessment_items as i', 'i.id', '=', 'x.item_id')
                ->join('gradebooks as b', 'b.id', '=', 'i.gradebook_id')->whereColumn('b.offering_id', '=', 'e.offering_id')->count(),
            'Published results' => $released($this->roster($faculty)->join('grades as g', 'g.enrolment_id', '=', 'e.id'))->count(),
            'Exams' => DB::table('examinations as x')->join('assessment_items as i', 'i.id', '=', 'x.item_id')
                ->join('gradebooks as b', 'b.id', '=', 'i.gradebook_id')
                ->whereIn('b.offering_id', $this->scope($faculty)->select('o.id'))->count(),
        ];
    }

    /** @return Builder the offerings of the scope, with the department and session the rollups group by */
    private function scope(?string $faculty): Builder
    {
        return DB::table('offerings as o')
            ->leftJoin('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->leftJoin('courses as c', 'c.id', '=', 'cc.course_id')
            ->leftJoin('departments as d', 'd.id', '=', 'c.department_id')
            ->leftJoin('semesters as t', 't.id', '=', 'o.semester_id')
            ->leftJoin('academic_sessions as s', 's.id', '=', 't.session_id')
            ->when($faculty, fn (Builder $query) => $query->where('d.faculty_id', $faculty));
    }

    /** @return Builder every registered seat of the scope, joined to the learner's account */
    private function roster(?string $faculty): Builder
    {
        return DB::table('enrolments as e')->join('students as p', 'p.id', '=', 'e.student_id')
            ->join('users as u', 'u.id', '=', 'p.user_id')
            ->where('e.status', EnrolmentStatus::Registered->value)
            ->whereIn('e.offering_id', $this->scope($faculty)->select('o.id'));
    }

    /** @return Builder the lesson visits that belong to the seat's own offering */
    private function visits(?string $faculty): Builder
    {
        return $this->roster($faculty)->join('lesson_progress as lp', 'lp.enrolment_id', '=', 'e.id')
            ->join('modules as m', 'm.id', '=', 'lp.module_id')->whereColumn('m.offering_id', '=', 'e.offering_id');
    }

    /**
     * @return array<string, string> seats per department, keyed the way the aggregate report labels one
     */
    private function departmentSeats(?string $faculty): array
    {
        return $this->roster($faculty)->join('offerings as o', 'o.id', '=', 'e.offering_id')
            ->leftJoin('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->leftJoin('courses as c', 'c.id', '=', 'cc.course_id')
            ->leftJoin('departments as d', 'd.id', '=', 'c.department_id')
            ->selectRaw('coalesce(d.code, ?) as unit, count(*) as seats', ['Unassigned'])
            ->groupBy('unit')->get()->mapWithKeys(fn ($row): array => [$row->unit => (string) $row->seats])->all();
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private function sorted(array $values): array
    {
        ksort($values);

        return $values;
    }
}
