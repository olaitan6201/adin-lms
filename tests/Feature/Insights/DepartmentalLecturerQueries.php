<?php

namespace Tests\Feature\Insights;

use App\Enums\EnrolmentStatus;
use App\Enums\PermissionCode;
use App\Enums\RoleCode;
use Illuminate\Support\Facades\DB;

/**
 * The lecturer workload rebuilt from the campus rows: which classes an account may open, which terms those
 * classes fall in, and what each class holds. Every read is a plain query over the tables the fixture filled —
 * not a call into the lecturer services — so a desk that lists a class its account was never granted, or counts
 * a seat nobody enrolled in that class, disagrees with this oracle instead of agreeing with itself.
 */
trait DepartmentalLecturerQueries
{
    /** @return list<string> the offerings allocated to this account's lecturer profile and granted to it */
    private function grantedClasses(string $account): array
    {
        return DB::table('teaching_allocations as a')
            ->join('lecturers as l', 'l.id', '=', 'a.lecturer_id')
            ->join('access_scopes as sc', 'sc.offering_id', '=', 'a.offering_id')
            ->join('role_grants as g', 'g.scope_id', '=', 'sc.id')
            ->join('roles as r', 'r.id', '=', 'g.role_id')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'r.id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('l.user_id', $account)
            ->where('g.user_id', $account)
            ->where('r.code', RoleCode::Lecturer->value)
            ->where('p.code', PermissionCode::RosterRead->value)
            ->distinct()
            ->pluck('a.offering_id')
            ->map(fn ($id): string => (string) $id)
            ->all();
    }

    /** @return list<array{id: string, label: string}> the terms of those classes, newest first */
    private function lecturerTerms(string $account): array
    {
        $rows = DB::table('semesters as t')
            ->join('academic_sessions as s', 's.id', '=', 't.session_id')
            ->join('offerings as o', 'o.semester_id', '=', 't.id')
            ->whereIn('o.id', $this->grantedClasses($account))
            ->orderByDesc('s.starts_on')->orderByDesc('t.starts_on')->orderByDesc('t.id')
            ->get(['t.id', 't.position', 's.label']);
        $terms = [];

        foreach ($rows as $row) {
            $terms[(string) $row->id] = $row->label.' · Semester '.$row->position;
        }

        return array_map(fn (string $id): array => ['id' => $id, 'label' => $terms[$id]], array_keys($terms));
    }

    /** @return list<array<string, string>> the classes of one term, in the order the workload desk prints them */
    private function lecturerClasses(string $account, string $term): array
    {
        $ids = DB::table('offerings as o')
            ->join('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->join('courses as c', 'c.id', '=', 'cc.course_id')
            ->where('o.semester_id', $term)
            ->whereIn('o.id', $this->grantedClasses($account))
            ->orderBy('c.code')->orderBy('o.section')->orderBy('o.id')
            ->pluck('o.id');

        return array_map(fn ($id): array => $this->classDetails((string) $id), $ids->all());
    }

    /**
     * @return array{classes: int, enrolled: int, completed: int, released_results: int} the desk header for one term
     */
    private function workloadTotals(string $account, string $term): array
    {
        $held = array_map(fn (array $class): array => $this->classTotals($class['id']), $this->lecturerClasses($account, $term));

        return [
            'classes' => count($held),
            'enrolled' => array_sum(array_column($held, 'enrolled')),
            'completed' => array_sum(array_column($held, 'completed')),
            'released_results' => array_sum(array_column($held, 'released_results')),
        ];
    }

    /** @return array<string, string> the class line the workload desk shows for one offering */
    private function classDetails(string $offering): array
    {
        $row = DB::table('offerings as o')
            ->join('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->join('courses as c', 'c.id', '=', 'cc.course_id')
            ->join('semesters as t', 't.id', '=', 'o.semester_id')
            ->join('academic_sessions as s', 's.id', '=', 't.session_id')
            ->where('o.id', $offering)
            ->first(['o.id', 'o.external_offering_id', 'c.code', 'cc.title', 'o.section', 'o.status', 'cc.credits', 's.label', 't.position']);

        return [
            'id' => (string) $row->id,
            'code' => (string) ($row->code ?? $row->external_offering_id ?? $row->id),
            'title' => (string) ($row->title ?? 'Course title pending'),
            'section' => (string) $row->section,
            'status' => (string) $row->status,
            'credits' => $row->credits,
            'term' => $row->label.' · Semester '.$row->position,
        ];
    }

    /** @return array{lecturer: string, staff_number: string} the profile the desk names as holding the class */
    private function allocationHolder(string $offering, string $account): array
    {
        $row = DB::table('teaching_allocations as a')
            ->join('lecturers as l', 'l.id', '=', 'a.lecturer_id')
            ->join('users as u', 'u.id', '=', 'l.user_id')
            ->where('a.offering_id', $offering)->where('l.user_id', $account)
            ->first(['u.full_name', 'l.staff_number']);

        return ['lecturer' => (string) $row->full_name, 'staff_number' => (string) $row->staff_number];
    }

    /**
     * @return array{enrolled: int, completed: int, released_results: int, average_percent: ?string}
     *                                                                                               the seats of one offering, of which only each seat's newest released result is counted
     */
    private function classTotals(string $offering): array
    {
        $seats = DB::table('enrolments')->where('offering_id', $offering)
            ->where('status', EnrolmentStatus::Registered->value);
        $held = $this->releasedResults($offering);
        $points = array_map(fn (object $grade): float => (float) $grade->total_percent, $held);

        return [
            'enrolled' => $seats->count(),
            'completed' => (clone $seats)->whereNotNull('completed_at')->count(),
            'released_results' => count($held),
            'average_percent' => $points === [] ? null : number_format(array_sum($points) / count($points), 2, '.', ''),
        ];
    }

    /** @return list<object> one released grade per registered seat of the offering, its newest released revision */
    private function releasedResults(string $offering): array
    {
        $grades = DB::table('grades as g')
            ->join('enrolments as e', 'e.id', '=', 'g.enrolment_id')
            ->where('e.offering_id', $offering)
            ->where('e.status', EnrolmentStatus::Registered->value)
            ->whereNotNull('g.approved_by')->whereNotNull('g.approved_at')
            ->where('g.moderation_status', 'approved')->where('g.published_at', '<=', now())
            ->get(['g.enrolment_id', 'g.revision', 'g.total_percent']);
        $newest = [];

        foreach ($grades as $grade) {
            $held = $newest[$grade->enrolment_id] ?? null;

            if ($held === null || (int) $grade->revision > (int) $held->revision) {
                $newest[$grade->enrolment_id] = $grade;
            }
        }

        return array_values($newest);
    }
}
