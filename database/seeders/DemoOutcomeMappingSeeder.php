<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Course and programme outcomes for selected demo courses, so the course desk
 * shows real outcome rows and their CCMAS mapping instead of the empty state
 * or an unmapped list. The curriculum comes from each course's newest
 * placement, which is the one the desk reads.
 */
final class DemoOutcomeMappingSeeder extends Seeder
{
    private const array PROGRAMME_OUTCOMES = [
        'computing' => [
            'Apply computational thinking to frame and solve problems.',
            'Design, build and evaluate software that meets stated requirements.',
            'Communicate technical work clearly to technical and non-technical audiences.',
        ],
        'accounting' => [
            'Prepare and interpret financial statements for reporting entities.',
            'Record and classify transactions using accounting standards.',
            'Communicate financial information and analyses clearly.',
        ],
    ];

    /** @var array<string, array{0: string, 1: list<array{0: string, 1: list<int>}>}> */
    private const array COURSE_OUTCOMES = [
        'DEMO-CSC101' => ['computing', [
            ['Describe how computer hardware and software components work together.', [1]],
            ['Explain how digital data is represented, stored and processed.', [1]],
            ['Use common productivity and development tools safely.', [2]],
        ]],
        'DEMO-CSC102' => ['computing', [
            ['Write structured programs using variables, control flow and functions.', [2]],
            ['Trace and debug a program to locate and correct logical errors.', [2]],
            ['Document a program and explain its design in writing.', [3]],
        ]],
        'ACC302' => ['accounting', [
            ['Explain the accounting equation and apply it to transactions.', [2]],
            ['Record transactions in journals and transfer to ledgers.', [2]],
            ['Prepare a trial balance and identify errors of principle.', [1]],
        ]],
    ];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new LogicException('The demo outcomes belong to the demo campus only.');
        }

        DB::transaction(function (): void {
            $programme = [];

            foreach (self::COURSE_OUTCOMES as $code => [$set, $outcomes]) {
                $listing = $this->listing($code);

                if ($listing === null) {
                    continue;
                }

                $programme[$listing->curriculum_id] ??= $this->programmeOutcomes(
                    $listing->curriculum_id,
                    self::PROGRAMME_OUTCOMES[$set],
                );

                foreach ($outcomes as [$statement, $targets]) {
                    $outcomeId = $this->courseOutcome($listing->id, $statement);

                    foreach ($targets as $target) {
                        DB::table('outcome_mappings')->insertOrIgnore([
                            'id' => (string) Str::uuid7(),
                            'course_outcome_id' => $outcomeId,
                            'programme_outcome_id' => $programme[$listing->curriculum_id][$target - 1],
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        });
    }

    private function listing(string $code): ?object
    {
        return DB::table('curriculum_courses as entries')
            ->join('curricula as versions', 'versions.id', '=', 'entries.curriculum_id')
            ->join('courses', 'courses.id', '=', 'entries.course_id')
            ->where('courses.code', $code)
            ->orderByDesc('versions.version')
            ->orderByDesc('entries.created_at')
            ->orderBy('entries.id')
            ->first(['entries.id', 'entries.curriculum_id']);
    }

    /**
     * @param  list<string>  $statements
     * @return list<string> Programme outcome ids, in statement order.
     */
    private function programmeOutcomes(string $curriculum, array $statements): array
    {
        return array_map(fn (string $statement): string => $this->programmeOutcome($curriculum, $statement), $statements);
    }

    private function programmeOutcome(string $curriculum, string $statement): string
    {
        $existing = DB::table('programme_outcomes')
            ->where('curriculum_id', $curriculum)
            ->where('statement', $statement)
            ->value('id');

        if (is_string($existing)) {
            return $existing;
        }

        $id = (string) Str::uuid7();
        DB::table('programme_outcomes')->insert([
            'id' => $id,
            'curriculum_id' => $curriculum,
            'statement' => $statement,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function courseOutcome(string $entry, string $statement): string
    {
        $existing = DB::table('course_outcomes')
            ->where('curriculum_course_id', $entry)
            ->where('statement', $statement)
            ->value('id');

        if (is_string($existing)) {
            return $existing;
        }

        $id = (string) Str::uuid7();
        DB::table('course_outcomes')->insert([
            'id' => $id,
            'curriculum_course_id' => $entry,
            'statement' => $statement,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }
}
