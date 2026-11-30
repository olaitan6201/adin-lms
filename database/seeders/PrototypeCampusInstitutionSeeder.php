<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The academic structure behind the prototype's four faculties: departments,
 * programmes, approved curricula, courses, published offerings and modules.
 * Counts are a consequence of these records, never stored on their own.
 */
final class PrototypeCampusInstitutionSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The prototype campus is for the local demo database only.');
        }
        if (DB::table('offerings')->where('external_offering_id', 'like', 'PROTO-%')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $officer = DB::table('users')->where('email', 'officer@demo.example.test')->value('id');
            $semester = DB::table('semesters as t')->join('academic_sessions as s', 's.id', '=', 't.session_id')
                ->where('s.label', '2026/27')->where('t.position', 1)->first(['t.id']);
            $levels = array_values($this->levels());
            $homes = $this->homes($officer);

            for ($index = 0; $index < 77; $index++) {
                $this->offering($index, $semester->id, $officer, $levels[$index % 2], $homes);
            }

            $this->draft('PROTO-ENG120-2026-1', 'ENG120', 'Modern Poetry', 'PROTO-BA-ENG', $semester->id);
            $this->draft('PROTO-NUR120-2026-1', 'NUR120', 'Community Health Nursing', 'PROTO-BNUR', $semester->id);
            $this->sharedRegister();
        });
    }

    /**
     * The merged Programme card reads levels from the shared register by code, so each
     * programme carries the levels its curriculum places courses at.
     */
    private function sharedRegister(): void
    {
        $programmes = DB::table('programmes')
            ->whereIn('code', ['DEMO-BSC', 'PROTO-BA-ENG', 'PROTO-BSC-ACC', 'PROTO-BNUR'])
            ->get(['id', 'code', 'name']);

        foreach ($programmes as $programme) {
            $shared = DB::table('academic_programmes')->where('code', $programme->code)->value('id')
                ?? $this->insert('academic_programmes', ['code' => $programme->code, 'name' => $programme->name]);
            $labels = DB::table('curriculum_courses as cc')
                ->join('curricula as c', 'c.id', '=', 'cc.curriculum_id')
                ->join('academic_levels as l', 'l.id', '=', 'cc.level_id')
                ->where('c.programme_id', $programme->id)
                ->where('c.version', 1)
                ->distinct()
                ->orderBy('l.label')
                ->pluck('l.label');

            foreach ($labels as $label) {
                if (DB::table('programme_levels')->where('academic_programme_id', $shared)->where('code', $label)->exists()) {
                    continue;
                }

                $this->insert('programme_levels', [
                    'academic_programme_id' => $shared, 'code' => $label, 'label' => $label,
                    'position' => intdiv((int) $label, 100),
                ]);
            }
        }
    }

    /** @return array<string, string> level label => id */
    private function levels(): array
    {
        $levels = [];
        foreach (['200', '300'] as $label) {
            $levels[$label] = DB::table('academic_levels')->where('label', $label)->value('id')
                ?? $this->insert('academic_levels', ['label' => $label]);
        }

        return $levels;
    }

    /** @return array<string, array{department: string, curriculum: string}> faculty => home records */
    private function homes(string $officer): array
    {
        $map = [
            'DEMO-SCI' => ['DEMO-CS', 'Computing', 'DEMO-BSC', null],
            'PROTO-ART' => ['PROTO-ENG', 'English and Literature', 'PROTO-BA-ENG', 'Arts and Education'],
            'PROTO-BUS' => ['PROTO-ACC', 'Accounting and Finance', 'PROTO-BSC-ACC', 'Business and Management'],
            'PROTO-HSC' => ['PROTO-NUR', 'Nursing Science', 'PROTO-BNUR', 'Health Sciences'],
        ];
        $homes = [];

        foreach ($map as $faculty => [$deptCode, $deptName, $programmeCode, $facultyName]) {
            $facultyId = DB::table('faculties')->where('code', $faculty)->value('id')
                ?? $this->insert('faculties', ['code' => $faculty, 'name' => $facultyName]);
            $department = DB::table('departments')->where('code', $deptCode)->value('id')
                ?? $this->insert('departments', ['faculty_id' => $facultyId, 'code' => $deptCode, 'name' => $deptName]);
            $programme = DB::table('programmes')->where('code', $programmeCode)->value('id')
                ?? $this->insert('programmes', ['department_id' => $department, 'code' => $programmeCode, 'name' => $deptName]);
            $curriculum = DB::table('curricula')->where('programme_id', $programme)->where('version', 1)->value('id')
                ?? $this->insert('curricula', [
                    'programme_id' => $programme, 'version' => 1, 'status' => 'approved',
                    'approved_by' => $officer, 'approved_at' => '2026-08-20 10:00:00',
                ]);
            $homes[$faculty] = ['department' => (string) $department, 'curriculum' => (string) $curriculum];
        }

        $english = DB::table('programmes')->where('code', 'PROTO-BA-ENG')->value('id');
        if (! DB::table('curricula')->where('programme_id', $english)->where('version', 2)->exists()) {
            $this->insert('curricula', ['programme_id' => $english, 'version' => 2, 'status' => 'reviewed']);
        }

        return $homes;
    }

    /** @param array<string, array{department: string, curriculum: string}> $homes */
    private function offering(int $index, string $semester, string $officer, string $level, array $homes): void
    {
        $faculty = ['DEMO-SCI', 'PROTO-ART', 'PROTO-BUS', 'PROTO-HSC'][$index % 4];
        $prefix = ['CSC', 'ENG', 'ACC', 'NUR'][$index % 4];
        $exam = $index === 2 || $index === 6;
        $code = $exam ? 'ACC'.(300 + intdiv($index, 4) + 1) : $prefix.(101 + intdiv($index, 4));
        $title = $exam ? 'Financial Reporting and Analysis' : $this->title($prefix).' '.mb_substr($code, 3);
        $course = $this->insert('courses', ['department_id' => $homes[$faculty]['department'], 'code' => $code]);
        $entry = $this->insert('curriculum_courses', [
            'curriculum_id' => $homes[$faculty]['curriculum'], 'course_id' => $course, 'title' => $title,
            'description' => "Semester one study of {$title} for the 2026/27 session.", 'credits' => 3,
            'level_id' => $level, 'semester_position' => 1, 'compulsory' => true,
        ]);
        $offering = $this->insert('offerings', [
            'external_offering_id' => "PROTO-{$code}-2026-1", 'curriculum_course_id' => $entry,
            'semester_id' => $semester, 'section' => 'A', 'status' => 'published', 'delivery_mode' => 'blended',
            'approved_by' => $officer, 'approved_at' => Carbon::parse('2026-09-01')->addDays(intdiv($index * 85, 77))->toDateTimeString(),
        ]);
        $this->modules($offering, $title);
    }

    private function title(string $prefix): string
    {
        return ['CSC' => 'Computing', 'ENG' => 'English Studies', 'ACC' => 'Accounting', 'NUR' => 'Nursing Science'][$prefix];
    }

    private function draft(string $reference, string $code, string $title, string $programme, string $semester): void
    {
        $home = DB::table('programmes as p')->join('departments as d', 'd.id', '=', 'p.department_id')
            ->join('curricula as c', 'c.programme_id', '=', 'p.id')->where('p.code', $programme)
            ->where('c.version', 1)->first(['d.id as department', 'c.id as curriculum']);
        $course = $this->insert('courses', ['department_id' => $home->department, 'code' => $code]);
        $entry = $this->insert('curriculum_courses', [
            'curriculum_id' => $home->curriculum, 'course_id' => $course, 'title' => $title,
            'description' => "A proposed elective in {$title}.", 'credits' => 3,
            'level_id' => DB::table('academic_levels')->where('label', '200')->value('id'),
            'semester_position' => 1, 'compulsory' => false,
        ]);
        $this->insert('offerings', [
            'external_offering_id' => $reference, 'curriculum_course_id' => $entry, 'semester_id' => $semester,
            'section' => 'A', 'status' => 'draft', 'delivery_mode' => 'online', 'created_at' => now()->subDays(2),
        ]);
    }

    private function modules(string $offering, string $title): void
    {
        $rows = [];
        foreach (range(1, 4) as $position) {
            $rows[] = [
                'id' => (string) Str::uuid7(), 'offering_id' => $offering, 'position' => $position,
                'title' => "Week {$position}: {$title}", 'kind' => 'chapter',
                'body' => 'Read the chapter and complete the discussion prompt.', 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        DB::table('modules')->insert($rows);
    }

    /** @param array<string, mixed> $attributes */
    private function insert(string $table, array $attributes): string
    {
        $id = (string) Str::uuid7();
        DB::table($table)->insert(['id' => $id] + $attributes + ['created_at' => now(), 'updated_at' => now()]);

        return $id;
    }
}
