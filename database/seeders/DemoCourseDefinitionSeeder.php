<?php

namespace Database\Seeders;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The prototype's course definition panel: the accounting course titles, the intermediate
 * description, its three learning outcomes and the introductory prerequisite.
 */
final class DemoCourseDefinitionSeeder extends Seeder
{
    private const array DEFINITIONS = [
        'ACC301' => [
            'Introduction to Financial Accounting',
            'An introduction to the accounting cycle for service and trading entities.',
        ],
        'ACC302' => [
            'Intermediate Financial Accounting',
            'Preparation and interpretation of financial statements for reporting entities, including the recognition, measurement and presentation of assets, liabilities and equity.',
        ],
    ];

    private const array OUTCOMES = [
        'Explain the accounting equation and apply it to transactions.',
        'Record transactions in journals and transfer to ledgers.',
        'Prepare a trial balance and identify errors of principle.',
    ];

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The prototype campus is for the local demo database only.');
        }

        DB::transaction(function (): void {
            foreach (self::DEFINITIONS as $code => [$title, $description]) {
                $this->courses($code)->update([
                    'title' => $title,
                    'description' => $description,
                    'updated_at' => now(),
                ]);
            }

            $entry = (string) $this->courses('ACC302')->value('id');
            if ($entry === '') {
                return;
            }

            foreach (self::OUTCOMES as $statement) {
                $recorded = DB::table('course_outcomes')
                    ->where('curriculum_course_id', $entry)
                    ->where('statement', $statement)
                    ->exists();
                if (! $recorded) {
                    DB::table('course_outcomes')->insert([
                        'id' => (string) Str::uuid7(),
                        'curriculum_course_id' => $entry,
                        'statement' => $statement,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            DB::table('prerequisites')->insertOrIgnore([
                'id' => (string) Str::uuid7(),
                'curriculum_course_id' => $entry,
                'required_course_id' => DB::table('courses')->where('code', 'ACC301')->value('id'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    private function courses(string $code): Builder
    {
        return DB::table('curriculum_courses')
            ->whereIn('course_id', DB::table('courses')->where('code', $code)->select('id'));
    }
}
