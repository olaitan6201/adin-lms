<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Science-faculty pathway versions: biology, chemistry and statistics options
 * across approval states, levels and coverage. Local demo database only.
 */
final class DemoScienceCurriculumSeeder extends Seeder
{
    use SeedsCurriculumPathways;

    /** Programme code, specialisation code, name, status and seeded courses. */
    private const array VERSIONS = [
        ['BSC', 'ECO', 'Ecology and Conservation', 'approved', [
            ['BSC301', 'Ecology and Conservation Practice', 'core', '100', 1, 3],
            ['BSC302', 'Applied Field Ecology', 'elective', '200', 2, 3],
        ]],
        ['BSC', 'ECO', 'Ecology and Conservation', 'draft', [
            ['BSC303', 'Conservation Genetics', 'elective', '200', 1, 2],
            ['BSC304', 'Research Methods in Biology', 'core', '300', 2, 2],
        ]],
        ['BSC', 'ZOO', 'Zoology', 'approved', [
            ['BSC305', 'Comparative Vertebrate Anatomy', 'core', '100', 1, 3],
        ]],
        ['BSC', 'ECO', 'Ecology and Conservation', 'reviewed', []],
        ['CHM', 'ANA', 'Analytical Chemistry', 'approved', [
            ['CHM201', 'Analytical Chemistry I', 'core', '200', 1, 3],
            ['CHM202', 'Instrumental Analysis', 'elective', '300', 2, 3],
        ]],
        ['CHM', 'ANA', 'Analytical Chemistry', 'draft', [
            ['CHM203', 'Spectroscopic Methods', 'elective', '300', 1, 2],
        ]],
        ['CHM', 'IND', 'Industrial Chemistry', 'approved', [
            ['CHM401', 'Industrial Process Chemistry', 'core', '400', 2, 3],
        ]],
        ['CHM', 'ANA', 'Analytical Chemistry', 'reviewed', []],
        ['MST', 'STA', 'Statistics', 'approved', [
            ['MST201', 'Probability Theory', 'core', '100', 1, 3],
            ['MST202', 'Applied Regression', 'elective', '200', 2, 2],
        ]],
        ['MST', 'STA', 'Statistics', 'draft', [
            ['MST203', 'Statistical Computing', 'core', '300', 1, 3],
        ]],
        ['MST', 'ACT', 'Actuarial Science', 'reviewed', [
            ['MST204', 'Life Contingencies', 'core', '200', 2, 3],
        ]],
    ];

    public function run(): void
    {
        $this->seedPathways(self::VERSIONS, 'ECO');
    }
}
