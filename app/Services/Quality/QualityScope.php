<?php

namespace App\Services\Quality;

use App\Enums\OfferingStatus;
use Illuminate\Support\Facades\DB;

/**
 * The part of the institution a compliance run covers, read from the records the checks walk
 * rather than from a typed-in label.
 */
final class QualityScope
{
    public function label(): string
    {
        return $this->sessions().', '.$this->faculties();
    }

    private function sessions(): string
    {
        $labels = DB::table('academic_sessions as session')
            ->join('semesters as term', 'term.session_id', '=', 'session.id')
            ->join('offerings as o', 'o.semester_id', '=', 'term.id')
            ->where('o.status', OfferingStatus::Published)
            // Grouped, not SELECT DISTINCT: PostgreSQL refuses to order a distinct select by a
            // column left out of the list, and one row per session is the identity being counted.
            ->groupBy(['session.id', 'session.label', 'session.starts_on'])
            ->orderBy('session.starts_on')->orderBy('session.id')
            ->pluck('session.label')->all();

        if ($labels === []) {
            return 'No published offerings';
        }

        return count($labels) > 2 ? count($labels).' academic sessions' : implode(' and ', $labels);
    }

    private function faculties(): string
    {
        $total = (int) DB::table('faculties')->count();
        $covered = (int) DB::table('offerings as o')
            ->join('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->join('courses as c', 'c.id', '=', 'cc.course_id')
            ->join('departments as d', 'd.id', '=', 'c.department_id')
            ->where('o.status', OfferingStatus::Published)
            ->distinct('d.faculty_id')
            ->count('d.faculty_id');

        if ($total === 0) {
            return 'no faculties recorded';
        }

        return $covered === $total ? "all {$total} faculties" : "{$covered} of {$total} faculties";
    }
}
