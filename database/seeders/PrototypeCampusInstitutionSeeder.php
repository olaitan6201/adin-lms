<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The prototype's academic hierarchy: three faculties, seven departments and seven
 * programmes with their curricula. The offering seeder adds the courses and sections.
 */
final class PrototypeCampusInstitutionSeeder extends Seeder
{
    /**
     * Programme code => [title, department code, home level, pathway-only approval].
     * MST reuses the demo programme and its approved curriculum.
     */
    private const array PROGRAMMES = [
        'BSC' => ['B.Sc. Biological Sciences', 'BSC', '300', true],
        'CHM' => ['B.Sc. Chemistry', 'CHM', '400', false],
        'ENG' => ['B.A. English and Linguistics', 'ENG', '200', false],
        'EDM' => ['B.Ed. Educational Management', 'EDM', '500', false],
        'ACC' => ['B.Sc. Accounting and Finance', 'ACC', '300', false],
        'ECN' => ['B.Sc. Economics', 'ECN', '100', true],
    ];

    /** A second curriculum carries each proposed elective, so it adds no approved units. */
    private const array DRAFTS = ['BSC' => 'draft', 'ENG' => 'reviewed'];

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The prototype campus is for the local demo database only.');
        }
        if (DB::table('faculties')->where('code', 'FA')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $officer = (string) DB::table('users')->where('email', 'officer@demo.example.test')->value('id');
            $this->levels();
            $records = $this->hierarchy($officer);

            foreach (self::DRAFTS as $code => $status) {
                if (! DB::table('curricula')->where('programme_id', $records[$code]['programme'])->where('version', 2)->exists()) {
                    $this->insert('curricula', ['programme_id' => $records[$code]['programme'], 'version' => 2, 'status' => $status]);
                }
            }
        });
    }

    /** @return array<string, array{department: string, programme: string, curriculum: string}> */
    private function hierarchy(string $officer): array
    {
        $science = $this->faculty('DEMO-SCI', 'FS', 'Faculty of Science');
        $arts = $this->faculty(null, 'FA', 'Faculty of Arts and Education');
        $business = $this->faculty(null, 'FB', 'Faculty of Business and Social Sciences');
        $departments = [
            'BSC' => $this->department(null, 'BSC', 'Biological Sciences', $science),
            'CHM' => $this->department(null, 'CHM', 'Chemistry', $science),
            'MST' => $this->department('DEMO-CS', 'MST', 'Mathematics and Statistics', $science),
            'ENG' => $this->department(null, 'ENG', 'English and Linguistics', $arts),
            'EDM' => $this->department(null, 'EDM', 'Educational Management', $arts),
            'ACC' => $this->department(null, 'ACC', 'Accounting and Finance', $business),
            'ECN' => $this->department(null, 'ECN', 'Economics', $business),
        ];

        $programme = $this->programme('DEMO-BSC', 'MST', 'B.Sc. Mathematics and Statistics', $departments['MST']);
        $records = ['MST' => [
            'department' => $departments['MST'],
            'programme' => $programme,
            'curriculum' => $this->curriculum($programme, $officer),
        ]];

        foreach (self::PROGRAMMES as $code => [$title, $department, , $pathway]) {
            $programme = $this->programme(null, $code, $title, $departments[$department]);
            $records[$code] = [
                'department' => $departments[$department],
                'programme' => $programme,
                'curriculum' => $pathway
                    ? $this->pathwayCurriculum($code, $title, $programme, $departments[$department], $officer)
                    : $this->curriculum($programme, $officer),
            ];
        }

        return $records;
    }

    /**
     * An approved curriculum attached to a general pathway only. The health check still
     * reports the programme as lacking a programme-level approval, while its credits
     * remain readable; the demo has exactly two outstanding sign-offs.
     */
    private function pathwayCurriculum(string $code, string $name, string $programme, string $department, string $officer): string
    {
        $academic = (string) (DB::table('academic_programmes')->where('code', $code)->value('id')
            ?? $this->insert('academic_programmes', ['code' => $code, 'name' => $name]));
        $specialization = $this->insert('specializations', ['department_id' => $department, 'code' => 'GEN', 'name' => 'General track']);
        $pathway = $this->insert('academic_pathways', ['specialization_id' => $specialization, 'academic_programme_id' => $academic]);

        return $this->insert('curricula', [
            'programme_id' => $programme, 'academic_programme_id' => $academic, 'academic_pathway_id' => $pathway,
            'version' => 1, 'status' => 'approved', 'approved_by' => $officer, 'approved_at' => '2026-08-20 10:00:00',
        ]);
    }

    private function curriculum(string $programme, string $officer): string
    {
        return (string) (DB::table('curricula')->where('programme_id', $programme)->where('version', 1)->value('id')
            ?? $this->insert('curricula', [
                'programme_id' => $programme, 'version' => 1, 'status' => 'approved',
                'approved_by' => $officer, 'approved_at' => '2026-08-20 10:00:00',
            ]));
    }

    private function levels(): void
    {
        foreach (['100', '200', '300', '400', '500'] as $label) {
            if (! DB::table('academic_levels')->where('label', $label)->exists()) {
                $this->insert('academic_levels', ['label' => $label]);
            }
        }
    }

    private function faculty(?string $from, string $code, string $name): string
    {
        if ($from !== null) {
            DB::table('faculties')->where('code', $from)->update(['code' => $code, 'name' => $name, 'updated_at' => now()]);
        }

        return (string) (DB::table('faculties')->where('code', $code)->value('id')
            ?? $this->insert('faculties', ['code' => $code, 'name' => $name]));
    }

    private function department(?string $from, string $code, string $name, string $faculty): string
    {
        if ($from !== null) {
            DB::table('departments')->where('code', $from)->update(['code' => $code, 'name' => $name, 'faculty_id' => $faculty, 'updated_at' => now()]);
        }

        return (string) (DB::table('departments')->where('code', $code)->value('id')
            ?? $this->insert('departments', ['faculty_id' => $faculty, 'code' => $code, 'name' => $name]));
    }

    private function programme(?string $from, string $code, string $name, string $department): string
    {
        if ($from !== null) {
            DB::table('programmes')->where('code', $from)->update(['code' => $code, 'name' => $name, 'department_id' => $department, 'updated_at' => now()]);
        }

        return (string) (DB::table('programmes')->where('code', $code)->value('id')
            ?? $this->insert('programmes', ['department_id' => $department, 'code' => $code, 'name' => $name]));
    }

    /** @param array<string, mixed> $attributes */
    private function insert(string $table, array $attributes): string
    {
        $id = (string) Str::uuid7();
        DB::table($table)->insert(['id' => $id] + $attributes + ['created_at' => now(), 'updated_at' => now()]);

        return $id;
    }
}
