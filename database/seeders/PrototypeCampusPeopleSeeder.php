<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The people behind the prototype campus: 1,692 learners and 95 lecturing staff,
 * their teaching allocations and semester registrations.
 */
final class PrototypeCampusPeopleSeeder extends Seeder
{
    private const FIRST = ['Ada', 'Tunde', 'Chioma', 'Emeka', 'Aisha', 'Ibrahim', 'Ngozi', 'Femi', 'Zainab', 'Yusuf', 'Blessing', 'Peter', 'Maryam', 'Chinedu', 'Folake', 'Obinna', 'Halima', 'Segun', 'Amina', 'Kelechi', 'Ifeoma', 'Bola', 'Sadiq', 'Ruth'];

    private const LAST = ['Okafor', 'Bello', 'Adeyemi', 'Nwosu', 'Ibrahim', 'Adebayo', 'Eze', 'Musa', 'Okonkwo', 'Balogun', 'Adeleke', 'Ogunleye', 'Chukwu', 'Yakubu', 'Ojo', 'Danjuma', 'Olawale', 'Uche'];

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The prototype campus is for the local demo database only.');
        }
        if (DB::table('users')->where('email', 'prototype.student.0001@demo.example.test')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $session = DB::table('academic_sessions')->where('label', '2026/27')->value('id');
            $programmes = DB::table('programmes')->orderBy('code')->pluck('id')->all();
            $level = DB::table('academic_levels')->where('label', '100')->value('id');
            $offerings = $this->publishedOfferings();
            $this->students($offerings, $session, $programmes, $level);
            $this->lecturers($offerings);
        });
    }

    /** @return list<object{id: string, faculty: string}> */
    private function publishedOfferings(): array
    {
        return DB::table('offerings as o')->join('curriculum_courses as c', 'c.id', '=', 'o.curriculum_course_id')
            ->join('courses as k', 'k.id', '=', 'c.course_id')->join('departments as d', 'd.id', '=', 'k.department_id')
            ->where('o.status', 'published')->where('o.external_offering_id', 'like', 'PROTO-%')
            ->orderBy('o.external_offering_id')->get(['o.id', 'o.external_offering_id', 'd.faculty_id'])
            ->map(fn (object $row): object => (object) ['id' => $row->id, 'faculty' => $row->faculty_id])
            ->all();
    }

    /**
     * @param  list<object{id: string, faculty: string}>  $offerings
     */
    private function students(array $offerings, string $session, array $programmes, string $level): void
    {
        $byCode = DB::table('offerings')->where('external_offering_id', 'like', 'PROTO-%')
            ->pluck('id', 'external_offering_id');
        $targets = array_fill(0, 68, $byCode['PROTO-ACC301-2026-1']);
        $targets = array_merge($targets, array_fill(0, 54, $byCode['PROTO-ACC302-2026-1']));
        $others = array_values(array_filter($offerings, fn (object $o): bool => ! in_array($o->id, [$byCode['PROTO-ACC301-2026-1'], $byCode['PROTO-ACC302-2026-1']], true)));
        foreach ($others as $index => $offering) {
            $targets = array_merge($targets, array_fill(0, $index < 70 ? 21 : 20, $offering->id));
        }

        $rows = ['users' => [], 'students' => [], 'student_sessions' => [], 'enrolments' => []];
        foreach ($targets as $index => $offering) {
            $number = $index + 1;
            $user = (string) Str::uuid7();
            $student = (string) Str::uuid7();
            $at = $this->moment($index, 1692, 88);
            $rows['users'][] = [
                'id' => $user, 'email' => sprintf('prototype.student.%04d@demo.example.test', $number),
                'full_name' => self::FIRST[$index % 24].' '.self::LAST[intdiv($index, 24) % 18],
                'status' => 'active', 'created_at' => $at, 'updated_at' => $at,
            ];
            $rows['students'][] = [
                'id' => $student, 'external_student_id' => sprintf('PROTO-STU-%04d', $number), 'user_id' => $user,
                'matric_number' => sprintf('AOU/2026/%04d', $number), 'status' => 'active',
                'created_at' => $at, 'updated_at' => $at,
            ];
            $rows['student_sessions'][] = [
                'id' => (string) Str::uuid7(), 'student_id' => $student, 'session_id' => $session,
                'programme_id' => $programmes[$index % count($programmes)], 'level_id' => $level,
                'created_at' => $at, 'updated_at' => $at,
            ];
            $rows['enrolments'][] = [
                'id' => (string) Str::uuid7(), 'offering_id' => $offering, 'student_id' => $student,
                'status' => 'registered', 'source_revision' => 1, 'enrolled_at' => $at, 'created_at' => $at, 'updated_at' => $at,
            ];
        }

        foreach ($rows as $table => $values) {
            foreach (array_chunk($values, 400) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
    }

    /** @param list<object{id: string}> $offerings */
    private function lecturers(array $offerings): void
    {
        $departments = DB::table('departments')->orderBy('code')->pluck('id')->all();
        $rows = ['users' => [], 'lecturers' => [], 'teaching_allocations' => []];
        foreach (range(1, 95) as $number) {
            $user = (string) Str::uuid7();
            $lecturer = (string) Str::uuid7();
            $at = $this->moment($number, 95, 88);
            $rows['users'][] = [
                'id' => $user, 'email' => sprintf('prototype.lecturer.%03d@demo.example.test', $number),
                'full_name' => self::FIRST[($number + 5) % 24].' '.self::LAST[($number + 9) % 18],
                'status' => 'active', 'created_at' => $at, 'updated_at' => $at,
            ];
            $rows['lecturers'][] = [
                'id' => $lecturer, 'user_id' => $user, 'staff_number' => sprintf('AOU/L/%04d', 1000 + $number),
                'department_id' => $departments[$number % count($departments)], 'created_at' => $at, 'updated_at' => $at,
            ];
            foreach ($this->allocationPairs($number) as $position => $offeringIndex) {
                $rows['teaching_allocations'][] = [
                    'id' => (string) Str::uuid7(), 'lecturer_id' => $lecturer, 'offering_id' => $offerings[$offeringIndex]->id,
                    'created_at' => $at->copy()->addDays($position), 'updated_at' => $at->copy()->addDays($position),
                ];
            }
        }

        foreach ($rows as $table => $values) {
            foreach (array_chunk($values, 400) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
    }

    /** @return list<int> offering positions this lecturer teaches */
    private function allocationPairs(int $number): array
    {
        return [$number <= 77 ? $number - 1 : $number - 78];
    }

    private function moment(int $index, int $total, int $days): Carbon
    {
        return Carbon::parse('2026-09-01 08:00:00')->addDays(intdiv($index * $days, max(1, $total)));
    }
}
