<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Business-faculty pathway versions: accounting and economics options across
 * approval states, levels and coverage. Local demo database only.
 */
final class DemoBusinessCurriculumSeeder extends Seeder
{
    use SeedsCurriculumPathways;

    /** Programme code, specialisation code, name, status and seeded courses. */
    private const array VERSIONS = [
        ['ACC', 'FIN', 'Financial Reporting', 'approved', [
            ['ACC401', 'Advanced Financial Reporting', 'core', '300', 1, 3],
            ['ACC402', 'Corporate Governance Reporting', 'elective', '400', 2, 3],
        ]],
        ['ACC', 'TAX', 'Taxation', 'approved', [
            ['ACC403', 'Taxation of Business Entities', 'core', '300', 2, 2],
        ]],
        ['ACC', 'FIN', 'Financial Reporting', 'draft', [
            ['ACC404', 'Integrated Reporting', 'elective', '400', 1, 2],
        ]],
        ['ACC', 'TAX', 'Taxation', 'reviewed', []],
        ['ECN', 'GEN', 'General track', 'reviewed', [
            ['ECN201', 'Econometrics I', 'core', '300', 1, 3],
            ['ECN202', 'Public Economics', 'elective', '300', 2, 2],
        ]],
        ['ECN', 'DEV', 'Development Economics', 'draft', []],
        ['ECN', 'MON', 'Monetary Economics', 'approved', [
            ['ECN203', 'Monetary Theory', 'core', '200', 1, 3],
            ['ECN204', 'Financial Markets', 'elective', '300', 2, 3],
        ]],
    ];

    public function run(): void
    {
        $this->seedPathways(self::VERSIONS, 'FIN');
    }
}
