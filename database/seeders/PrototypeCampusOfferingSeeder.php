<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The prototype's sections: one published offering per curriculum course with its
 * chapter modules, two proposed electives, and the shared register levels.
 */
final class PrototypeCampusOfferingSeeder extends Seeder
{
    /** Credits per section in order; the totals equal each programme's unit count. */
    private const array CREDITS = [
        'BSC' => [2, 2, 2, 2, 2, 2, 2, 2, 2, 2, 2, 2],
        'CHM' => [2, 2, 2, 2, 2, 2, 2, 2, 2, 2, 2],
        'MST' => [3, 3, 3, 3, 3],
        'ENG' => [2, 2, 2, 2, 2, 2, 2, 2, 2, 1, 1, 1, 1, 1],
        'EDM' => [2, 2, 2, 2, 2, 2, 2, 1, 1, 1, 1, 1, 1],
        'ACC' => [3, 3, 3, 3, 3, 3, 3, 2, 2],
        'ECN' => [2, 2, 2, 2, 2, 2, 2, 1, 1, 1, 1, 1, 1],
    ];

    private const array TITLES = [
        'BSC' => 'B.Sc. Biological Sciences',
        'CHM' => 'B.Sc. Chemistry',
        'MST' => 'B.Sc. Mathematics and Statistics',
        'ENG' => 'B.A. English and Linguistics',
        'EDM' => 'B.Ed. Educational Management',
        'ACC' => 'B.Sc. Accounting and Finance',
        'ECN' => 'B.Sc. Economics',
    ];

    private const array LEVELS = [
        'BSC' => '300', 'CHM' => '400', 'MST' => '100', 'ENG' => '200', 'EDM' => '500', 'ACC' => '300', 'ECN' => '100',
    ];

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The prototype campus is for the local demo database only.');
        }
        if (DB::table('offerings')->where('external_offering_id', 'like', 'PROTO-%')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $officer = (string) DB::table('users')->where('email', 'officer@demo.example.test')->value('id');
            $semester = (string) DB::table('semesters as t')->join('academic_sessions as s', 's.id', '=', 't.session_id')
                ->where('s.label', '2026/27')->where('t.position', 1)->value('t.id');
            $levels = DB::table('academic_levels')->pluck('id', 'label');
            $programmes = $this->programmes();

            foreach (array_keys(self::CREDITS) as $code) {
                foreach (self::CREDITS[$code] as $position => $credit) {
                    $this->offering($programmes[$code], $code, $position + 1, $credit, $levels, $semester, $officer);
                }
            }

            $this->drafts($programmes, $levels, $semester);
            $this->sharedRegister();
        });
    }

    /** @return array<string, array{programme: string, department: string, curriculum: string}> */
    private function programmes(): array
    {
        $records = [];
        foreach (array_keys(self::CREDITS) as $code) {
            $programme = DB::table('programmes')->where('code', $code)->first(['id', 'department_id']);
            $records[$code] = [
                'programme' => $programme->id,
                'department' => $programme->department_id,
                'curriculum' => (string) DB::table('curricula')->where('programme_id', $programme->id)->where('version', 1)->value('id'),
            ];
        }

        return $records;
    }

    /** @param array{programme: string, department: string, curriculum: string} $record */
    private function offering(array $record, string $code, int $position, int $credit, $levels, string $semester, string $officer): void
    {
        $courseCode = $this->courseCode($code, $position);
        $course = $this->insert('courses', ['department_id' => $record['department'], 'code' => $courseCode]);
        $entry = $this->insert('curriculum_courses', [
            'curriculum_id' => $record['curriculum'], 'course_id' => $course,
            'title' => self::TITLES[$code].' — '.$courseCode, 'description' => "Semester one study for {$courseCode}.",
            'credits' => $credit, 'level_id' => $levels[self::LEVELS[$code]],
            'semester_position' => 1, 'compulsory' => true,
        ]);
        $offering = $this->insert('offerings', [
            'external_offering_id' => "PROTO-{$courseCode}-2026-1", 'curriculum_course_id' => $entry,
            'semester_id' => $semester, 'section' => 'A', 'status' => 'published', 'delivery_mode' => 'blended',
            'approved_by' => $officer,
            'approved_at' => Carbon::parse('2026-09-01')->addDays(($position * 3) % 90)->toDateTimeString(),
        ]);
        $this->modules($offering, $courseCode);
    }

    /** @param array<string, array{programme: string, department: string}> $programmes */
    private function drafts(array $programmes, $levels, string $semester): void
    {
        $papers = ['BSC' => ['BSC120', 'Cell Biology', '300'], 'ENG' => ['ENG120', 'Modern Poetry', '200']];

        foreach ($papers as $code => [$courseCode, $title, $level]) {
            $curriculum = (string) DB::table('curricula')->where('programme_id', $programmes[$code]['programme'])->where('version', 2)->value('id');
            $course = $this->insert('courses', ['department_id' => $programmes[$code]['department'], 'code' => $courseCode]);
            $entry = $this->insert('curriculum_courses', [
                'curriculum_id' => $curriculum, 'course_id' => $course, 'title' => $title,
                'description' => "A proposed elective in {$title}.", 'credits' => 1,
                'level_id' => $levels[$level], 'semester_position' => 1, 'compulsory' => false,
            ]);
            $this->insert('offerings', [
                'external_offering_id' => "PROTO-{$courseCode}-2026-1", 'curriculum_course_id' => $entry,
                'semester_id' => $semester, 'section' => 'A', 'status' => 'draft', 'delivery_mode' => 'online',
                'created_at' => now()->subDays(2),
            ]);
        }
    }

    private function courseCode(string $programme, int $position): string
    {
        if ($programme === 'ACC' && $position <= 2) {
            return 'ACC'.(300 + $position);
        }

        return $programme.(100 + ($programme === 'ACC' ? $position - 2 : $position));
    }

    private function modules(string $offering, string $course): void
    {
        $rows = [];
        foreach (range(1, 4) as $position) {
            $rows[] = [
                'id' => (string) Str::uuid7(), 'offering_id' => $offering, 'position' => $position,
                'title' => "Week {$position}: {$course}", 'kind' => 'chapter',
                'body' => 'Read the chapter and complete the discussion prompt.', 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        DB::table('modules')->insert($rows);
    }

    private function sharedRegister(): void
    {
        foreach (DB::table('programmes')->orderBy('code')->get(['id', 'code', 'name']) as $programme) {
            $academic = (string) (DB::table('academic_programmes')->where('code', $programme->code)->value('id')
                ?? $this->insert('academic_programmes', ['code' => $programme->code, 'name' => $programme->name]));
            $labels = DB::table('curriculum_courses as cc')
                ->join('curricula as c', 'c.id', '=', 'cc.curriculum_id')
                ->join('academic_levels as l', 'l.id', '=', 'cc.level_id')
                ->where('c.programme_id', $programme->id)->where('c.version', 1)
                ->distinct()->orderBy('l.label')->pluck('l.label');

            foreach ($labels as $label) {
                if (! DB::table('programme_levels')->where('academic_programme_id', $academic)->where('code', $label)->exists()) {
                    $this->insert('programme_levels', [
                        'academic_programme_id' => $academic, 'code' => $label, 'label' => $label,
                        'position' => intdiv((int) $label, 100),
                    ]);
                }
            }
        }
    }

    /** @param array<string, mixed> $attributes */
    private function insert(string $table, array $attributes): string
    {
        $id = (string) Str::uuid7();
        DB::table($table)->insert(['id' => $id] + $attributes + ['created_at' => now(), 'updated_at' => now()]);

        return $id;
    }
}
