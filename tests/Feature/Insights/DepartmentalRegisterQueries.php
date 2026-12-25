<?php

namespace Tests\Feature\Insights;

use App\Enums\EnrolmentStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The rows behind the class roster, the attendance download and the study pods of one offering: who is seated,
 * what the registers leave them, and how the download writes those lines. Reads are plain queries over the tables
 * the fixture filled, so a report that counts an unenrolled learner, a cancelled class or an excused mark as
 * absent disagrees with this oracle instead of agreeing with itself.
 */
trait DepartmentalRegisterQueries
{
    /** @return array{total: int, rows: list<array<string, mixed>>} the roster of registered seats, as the desk reads it */
    private function rosterLines(string $offering): array
    {
        $lessons = DB::table('modules')->where('offering_id', $offering)->count();
        $done = $this->completedLessons($offering);
        $rows = DB::table('enrolments as e')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->where('e.offering_id', $offering)
            ->where('e.status', EnrolmentStatus::Registered->value)
            ->orderByRaw("coalesce(u.full_name, '')")->orderBy('e.id')
            ->get(['e.id', 'u.full_name', 's.matric_number'])
            ->map(fn (object $seat): array => [
                'id' => (string) $seat->id,
                'name' => $seat->full_name ?? 'Unassigned learner',
                'matric' => $seat->matric_number ?? '—',
                'completion' => $lessons === 0
                    ? null
                    : (int) round(100 * (int) ($done[$seat->id] ?? 0) / $lessons),
            ])
            ->all();

        return ['total' => count($rows), 'rows' => $rows];
    }

    /**
     * @return list<array{name: string, matric: string, present: int, total: int, percent: int}> the learners a
     *                                                                                           register of this offering holds marks for, weakest attendance first
     */
    private function attendedSeats(string $offering): array
    {
        $classes = DB::table('classes')->where('offering_id', $offering)->where('status', '!=', 'cancelled')->pluck('id');
        $learners = DB::table('enrolments as e')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->where('e.offering_id', $offering)->where('e.status', EnrolmentStatus::Registered->value)
            ->orderBy('e.student_id')
            ->get(['u.id as learner', 'u.full_name', 's.matric_number', 's.source_name']);
        $cohort = [];

        foreach ($learners as $learner) {
            $marks = $this->attendedMarks($classes, $learner->learner);

            if ($marks === []) {
                continue;
            }

            $present = count(array_filter($marks, fn (string $status): bool => $status === 'present'));
            $cohort[] = [
                'name' => $learner->full_name ?? $learner->source_name ?? 'Student without profile name',
                'matric' => $learner->matric_number ?? 'No matric number',
                'present' => $present,
                'total' => count($marks),
                'percent' => (int) round(100 * $present / count($marks)),
            ];
        }

        usort($cohort, fn (array $a, array $b): int => $a['percent'] <=> $b['percent']);

        return array_slice($cohort, 0, 50);
    }

    /** @return list<string> the counted marks of one learner across this offering's classes */
    private function attendedMarks(Collection $classes, string $learner): array
    {
        return DB::table('attendance')->whereIn('class_id', $classes)->where('user_id', $learner)
            ->whereIn('status', ['present', 'absent'])->pluck('status')->all();
    }

    /** @return list<list<string|int>> the attendance report the download writes for one offering */
    private function attendanceLines(string $offering): array
    {
        $course = $this->courseCode($offering);
        $lines = array_map(fn (array $learner): array => [
            $course,
            $learner['name'],
            $learner['matric'],
            $learner['present'],
            $learner['total'] - $learner['present'],
            $learner['total'],
            $learner['percent'].'%',
            $learner['percent'] < 50 ? 'Below threshold' : ($learner['percent'] < 75 ? 'Watch' : 'Good'),
        ], $this->attendedSeats($offering));

        return array_map(fn (array $line): array => array_map($this->safeCell(...), $line), $lines);
    }

    private function courseCode(string $offering): string
    {
        return (string) (DB::table('offerings as o')
            ->join('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->join('courses as c', 'c.id', '=', 'cc.course_id')
            ->where('o.id', $offering)->value('c.code')
            ?? DB::table('offerings')->where('id', $offering)->value('external_offering_id'));
    }

    /** @return list<array{id: string, name: string, members: int, lessons: int}> the study pods of one offering */
    private function studyPods(string $offering): array
    {
        $done = $this->completedLessons($offering);

        return DB::table('study_groups as g')->where('g.offering_id', $offering)
            ->orderBy('g.name')->orderBy('g.id')->get(['g.id', 'g.name'])
            ->map(function (object $group) use ($offering, $done): array {
                $members = DB::table('group_members as gm')->join('enrolments as e', 'e.id', '=', 'gm.enrolment_id')
                    ->where('gm.group_id', $group->id)->where('e.offering_id', $offering)
                    ->where('e.status', EnrolmentStatus::Registered->value)
                    ->pluck('e.id');
                $lessons = array_sum(array_map(fn ($id): int => (int) ($done[$id] ?? 0), $members->all()));

                return [
                    'id' => (string) $group->id,
                    'name' => (string) $group->name,
                    'members' => $members->count(),
                    'lessons' => $lessons,
                ];
            })->all();
    }

    /** @return array<string, int> completed lessons per enrolment, of this offering's own modules */
    private function completedLessons(string $offering): array
    {
        return DB::table('lesson_progress as lp')
            ->join('modules as m', 'm.id', '=', 'lp.module_id')
            ->where('m.offering_id', $offering)->whereNotNull('lp.completed_at')
            ->groupBy('lp.enrolment_id')
            ->selectRaw('lp.enrolment_id as enrolment, COUNT(*) as total')
            ->get()->pluck('total', 'enrolment')->mapWithKeys(fn ($total, $enrolment): array => [
                (string) $enrolment => (int) $total,
            ])->all();
    }

    /** A value that would open a spreadsheet cell is held off the formula bar before it is written. */
    private function safeCell(string|int $value): string|int
    {
        if (! is_string($value)) {
            return $value;
        }

        return preg_match('/^\s*[=+@\-\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
