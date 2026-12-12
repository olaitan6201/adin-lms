<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The people behind the prototype campus: 1,692 learners and 95 lecturing staff,
 * of whom 76 hold active accounts, across the seven departments.
 */
final class DemoPeopleSeeder extends Seeder
{
    private const FIRST = ['Ada', 'Tunde', 'Chioma', 'Emeka', 'Aisha', 'Ibrahim', 'Ngozi', 'Femi', 'Zainab', 'Yusuf', 'Blessing', 'Peter', 'Maryam', 'Chinedu', 'Folake', 'Obinna', 'Halima', 'Segun', 'Amina', 'Kelechi', 'Ifeoma', 'Bola', 'Sadiq', 'Ruth'];

    private const LAST = ['Okafor', 'Bello', 'Adeyemi', 'Nwosu', 'Ibrahim', 'Adebayo', 'Eze', 'Musa', 'Okonkwo', 'Balogun', 'Adeleke', 'Ogunleye', 'Chukwu', 'Yakubu', 'Ojo', 'Danjuma', 'Olawale', 'Uche'];

    /** Department => learners with a session profile; the totals match the structure desk. */
    private const LEARNERS = ['ACC' => 402, 'BSC' => 268, 'CHM' => 141, 'MST' => 203, 'ENG' => 311, 'EDM' => 187, 'ECN' => 174];

    /** Department => [active lecturing staff, suspended accounts that still hold allocations]. */
    private const LECTURERS = ['BSC' => [14, 3], 'CHM' => [9, 2], 'MST' => [10, 2], 'ENG' => [12, 3], 'EDM' => [10, 2], 'ACC' => [13, 4], 'ECN' => [8, 3]];

    /** Home level of each programme, whose code is also its department code. */
    private const LEVELS = ['ACC' => '300', 'BSC' => '300', 'CHM' => '400', 'MST' => '100', 'ENG' => '200', 'EDM' => '500', 'ECN' => '100'];

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The prototype campus is for the local demo database only.');
        }
        if (DB::table('users')->where('email', 'prototype.student.0001@demo.example.test')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $this->learners(
                (string) DB::table('academic_sessions')->where('label', '2026/2027')->value('id'),
                DB::table('academic_levels')->pluck('id', 'label'),
            );
            $this->lecturers();
        });
    }

    private function learners(string $session, $levels): void
    {
        $exams = DB::table('offerings')
            ->whereIn('external_offering_id', ['PROTO-ACC301-2026-1', 'PROTO-ACC302-2026-1'])
            ->pluck('id', 'external_offering_id');
        $published = $this->publishedSections();
        $programmes = DB::table('programmes')->pluck('id', 'code');
        $cursors = array_fill_keys(array_keys(self::LEARNERS), 0);
        $placements = [];
        foreach (self::LEARNERS as $code => $count) {
            $placements = array_merge($placements, array_fill(0, $count, $code));
        }
        // Six registrations await programme placement, so the session counts stay exact.
        $placements = array_merge($placements, array_fill(0, 6, null));
        $rows = ['users' => [], 'students' => [], 'student_sessions' => [], 'enrolments' => []];

        foreach ($placements as $index => $department) {
            $number = $index + 1;
            $at = $this->moment($index, count($placements), 88);
            $user = (string) Str::uuid7();
            $student = (string) Str::uuid7();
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
            if ($department !== null) {
                $rows['student_sessions'][] = [
                    'id' => (string) Str::uuid7(), 'student_id' => $student, 'session_id' => $session,
                    'programme_id' => $programmes[$department], 'level_id' => $levels[self::LEVELS[$department]],
                    'created_at' => $at, 'updated_at' => $at,
                ];
            }
            $rows['enrolments'][] = [
                'id' => (string) Str::uuid7(), 'offering_id' => $this->section($exams, $published, $cursors, $index, $department),
                'student_id' => $student, 'status' => 'registered', 'source_revision' => 1,
                'enrolled_at' => $at, 'created_at' => $at, 'updated_at' => $at,
            ];
        }

        $this->store($rows);
    }

    /** @return array<string, list<string>> department code => published section ids, plus ALL */
    private function publishedSections(): array
    {
        $rows = DB::table('offerings as o')
            ->join('curriculum_courses as c', 'c.id', '=', 'o.curriculum_course_id')
            ->join('courses as k', 'k.id', '=', 'c.course_id')
            ->join('departments as d', 'd.id', '=', 'k.department_id')
            ->where('o.status', 'published')
            ->whereNotIn('o.external_offering_id', ['PROTO-ACC301-2026-1', 'PROTO-ACC302-2026-1'])
            ->orderBy('o.external_offering_id')
            ->get(['o.id', 'd.code']);
        $sections = ['ALL' => $rows->pluck('id')->all()];
        foreach ($rows as $row) {
            $sections[$row->code][] = $row->id;
        }

        return $sections;
    }

    /**
     * Each candidate takes one section of their own department; the two examination
     * sections keep their published candidate numbers.
     *
     * @param  array<string, list<string>>  $published
     * @param  array<string, int>  $cursors
     */
    private function section($exams, array $published, array &$cursors, int $index, ?string $department): string
    {
        if ($index < 68) {
            return $exams['PROTO-ACC301-2026-1'];
        }
        if ($index < 122) {
            return $exams['PROTO-ACC302-2026-1'];
        }
        if ($department === null) {
            return $published['ALL'][$index % count($published['ALL'])];
        }

        $sections = $published[$department];

        return $sections[$cursors[$department]++ % count($sections)];
    }

    private function lecturers(): void
    {
        $departments = DB::table('departments')->pluck('id', 'code');
        $sections = DB::table('offerings')->where('status', 'published')->where('external_offering_id', 'like', 'PROTO-%')
            ->orderBy('external_offering_id')->pluck('id')->all();
        $people = [];
        foreach (self::LECTURERS as $code => [$active, $suspended]) {
            $people = array_merge($people, array_fill(0, $active, [$code, 'active']), array_fill(0, $suspended, [$code, 'suspended']));
        }
        $rows = ['users' => [], 'lecturers' => [], 'teaching_allocations' => []];

        foreach ($people as $index => [$code, $status]) {
            $number = $index + 1;
            $at = $this->moment($index, count($people), 88);
            $user = (string) Str::uuid7();
            $lecturer = (string) Str::uuid7();
            $rows['users'][] = [
                'id' => $user, 'email' => sprintf('prototype.lecturer.%03d@demo.example.test', $number),
                'full_name' => self::FIRST[($number + 5) % 24].' '.self::LAST[($number + 9) % 18],
                'status' => $status, 'created_at' => $at, 'updated_at' => $at,
            ];
            $rows['lecturers'][] = [
                'id' => $lecturer, 'user_id' => $user, 'staff_number' => sprintf('AOU/L/%04d', 1000 + $number),
                'department_id' => $departments[$code], 'created_at' => $at, 'updated_at' => $at,
            ];
            $rows['teaching_allocations'][] = [
                'id' => (string) Str::uuid7(), 'lecturer_id' => $lecturer, 'offering_id' => $sections[$index % count($sections)],
                'created_at' => $at, 'updated_at' => $at,
            ];
        }

        $this->store($rows);
        $this->nameLeads($rows['teaching_allocations']);
    }

    /**
     * The first lecturer allocated to an offering answers for it, so the delivery drawer shows a
     * lead on a seeded campus instead of an empty field on every row.
     *
     * @param  list<array<string, mixed>>  $allocations
     */
    private function nameLeads(array $allocations): void
    {
        $leads = [];

        foreach ($allocations as $allocation) {
            $leads[$allocation['offering_id']] ??= $allocation['lecturer_id'];
        }

        foreach ($leads as $offeringId => $lecturerId) {
            DB::table('offerings')->where('id', $offeringId)->update(['lead_lecturer_id' => $lecturerId]);
        }
    }

    /** @param array<string, list<array<string, mixed>>> $rows */
    private function store(array $rows): void
    {
        foreach ($rows as $table => $values) {
            foreach (array_chunk($values, 400) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
    }

    private function moment(int $index, int $total, int $days): Carbon
    {
        return Carbon::parse('2026-09-01 08:00:00')->addDays(intdiv($index * $days, max(1, $total)));
    }
}
