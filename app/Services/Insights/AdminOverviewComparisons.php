<?php

namespace App\Services\Insights;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingStatus;
use Illuminate\Support\Facades\DB;

/**
 * The previous session's published counts, used only to state a movement. When
 * no earlier session exists the caller reports that rather than inventing one.
 */
final class AdminOverviewComparisons
{
    /** @return array{students: int, offerings: int, lecturers: int, material: int|null}|null */
    public function previous(string $startedOn): ?array
    {
        $session = DB::table('academic_sessions')
            ->where('starts_on', '<', $startedOn)
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->first(['id']);

        if ($session === null) {
            return null;
        }

        $published = DB::table('offerings as o')
            ->join('semesters as t', 't.id', '=', 'o.semester_id')
            ->where('t.session_id', $session->id)
            ->where('o.status', OfferingStatus::Published);

        $offerings = (clone $published)->count();
        $lecturers = (clone $published)
            ->join('teaching_allocations as ta', 'ta.offering_id', '=', 'o.id')
            ->distinct()
            ->count('ta.lecturer_id');
        $students = DB::table('enrolments as e')
            ->join('offerings as o', 'o.id', '=', 'e.offering_id')
            ->join('semesters as t', 't.id', '=', 'o.semester_id')
            ->where('t.session_id', $session->id)
            ->where('e.status', EnrolmentStatus::Registered)
            ->distinct()
            ->count('e.student_id');

        return [
            'students' => $students,
            'offerings' => $offerings,
            'lecturers' => $lecturers,
            'material' => $this->material($session->id),
        ];
    }

    private function material(string $sessionId): ?int
    {
        $modules = DB::table('offerings as o')
            ->join('semesters as t', 't.id', '=', 'o.semester_id')
            ->where('t.session_id', $sessionId)
            ->where('o.status', OfferingStatus::Published)
            ->join('modules as m', 'm.offering_id', '=', 'o.id')
            ->select('m.id')
            ->selectRaw('(select min(lp.completed_at) from lesson_progress lp where lp.module_id = m.id and lp.completed_at is not null) as first_at')
            ->get();

        if ($modules->isEmpty()) {
            return null;
        }

        $covered = $modules->filter(fn (object $module): bool => $module->first_at !== null)->count();

        return (int) round(100 * $covered / $modules->count());
    }
}
