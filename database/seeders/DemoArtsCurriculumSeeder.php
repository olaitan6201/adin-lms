<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Arts and education pathway versions: English and educational-management
 * options across approval states, levels and coverage. Local demo database only.
 */
final class DemoArtsCurriculumSeeder extends Seeder
{
    use SeedsCurriculumPathways;

    /** Programme code, specialisation code, name, status and seeded courses. */
    private const array VERSIONS = [
        ['ENG', 'LIT', 'Literature and Culture', 'approved', [
            ['ENG201', 'Literary Theory', 'core', '100', 1, 2],
            ['ENG202', 'Postcolonial Literature', 'elective', '200', 2, 2],
        ]],
        ['ENG', 'WRI', 'Creative Writing', 'draft', [
            ['ENG203', 'Writing for Performance', 'elective', '100', 1, 2],
        ]],
        ['ENG', 'LIT', 'Literature and Culture', 'reviewed', [
            ['ENG204', 'Modernism and After', 'core', '200', 2, 2],
        ]],
        ['EDM', 'ADM', 'Educational Administration', 'approved', [
            ['EDM401', 'School Leadership', 'core', '400', 1, 3],
            ['EDM402', 'Education Policy Analysis', 'elective', '500', 2, 3],
        ]],
        ['EDM', 'ADM', 'Educational Administration', 'draft', [
            ['EDM403', 'Institutional Governance', 'core', '500', 1, 2],
        ]],
        ['EDM', 'ADM', 'Educational Administration', 'reviewed', []],
    ];

    public function run(): void
    {
        $this->seedPathways(self::VERSIONS, 'LIT');
    }
}
