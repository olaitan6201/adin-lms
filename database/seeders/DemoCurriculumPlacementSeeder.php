<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Completes every demo curriculum placement so both academic-core tabs filter on
 * real levels, semesters and requirement categories. Local demo database only.
 */
final class DemoCurriculumPlacementSeeder extends Seeder
{
    /** The first programme level a curriculum places courses at. */
    private const array BASE_LEVELS = [
        'BSC' => '100',
        'ECN' => '200',
        'CHM' => '300',
        'ENG' => '100',
        'EDM' => '400',
        'ACC' => '300',
        'MST' => '100',
        'DEMO-BSC' => '100',
    ];

    private const array CATEGORIES = ['core', 'core', 'elective', 'core', 'general_studies'];

    private ?string $officer = null;

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The prototype campus is for the local demo database only.');
        }

        $this->officer = DB::table('users')->where('email', 'officer@demo.example.test')->value('id');

        DB::transaction(function (): void {
            $this->levels();
            $this->placements();
        });
    }

    private function levels(): void
    {
        foreach (DB::table('academic_programmes')->pluck('id') as $programme) {
            foreach (['100', '200', '300', '400', '500'] as $label) {
                $exists = DB::table('programme_levels')
                    ->where('academic_programme_id', $programme)
                    ->where('code', $label)
                    ->exists();

                if (! $exists) {
                    DB::table('programme_levels')->insert([
                        'id' => (string) Str::uuid7(),
                        'academic_programme_id' => $programme,
                        'code' => $label,
                        'label' => $label,
                        'position' => intdiv((int) $label, 100),
                        'revision_number' => 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    private function placements(): void
    {
        // Legacy versions cannot carry the complete tuple, so the join skips them.
        $curricula = DB::table('curricula as versions')
            ->join('academic_programmes as programmes', 'programmes.id', '=', 'versions.academic_programme_id')
            ->get([
                'versions.id',
                'versions.status',
                'versions.academic_programme_id as programme',
                'programmes.code as programme_code',
            ]);

        foreach ($curricula as $curriculum) {
            $entries = DB::table('curriculum_courses')
                ->where('curriculum_id', $curriculum->id)
                ->whereNull('programme_level_id')
                ->orderBy('id')
                ->get(['id', 'course_id', 'title', 'description', 'credits']);

            foreach ($entries as $index => $entry) {
                $this->place($curriculum, $entry, $index, count($entries));
            }
        }
    }

    private function place(object $curriculum, object $entry, int $index, int $total): void
    {
        $base = (int) (self::BASE_LEVELS[$curriculum->programme_code] ?? 100);
        $label = (string) ($index * 2 >= $total ? min($base + 100, 500) : $base);
        $level = DB::table('programme_levels')
            ->where('academic_programme_id', $curriculum->programme)
            ->where('code', $label)
            ->value('id');

        if ($level === null) {
            return;
        }

        $category = self::CATEGORIES[$index % count(self::CATEGORIES)];

        DB::table('curriculum_courses')->where('id', $entry->id)->update([
            'course_revision_id' => $this->revision($entry, $curriculum->status),
            'academic_programme_id' => $curriculum->programme,
            'programme_level_id' => $level,
            'category' => $category,
            'requirement_mode' => $category === 'elective' ? 'choice' : 'individual',
            'semester_position' => $index % 2 + 1,
            'updated_at' => now(),
        ]);
    }

    private function revision(object $entry, string $status): string
    {
        $existing = DB::table('course_revisions')
            ->where('course_id', $entry->course_id)
            ->where('revision_number', 1)
            ->value('id');

        if ($existing !== null) {
            return (string) $existing;
        }

        $id = (string) Str::uuid7();
        DB::table('course_revisions')->insert([
            'id' => $id,
            'course_id' => $entry->course_id,
            'revision_number' => 1,
            'title' => $entry->title,
            'description' => $entry->description,
            'standard_units' => $entry->credits,
            'status' => $status,
            'approved_by' => $status === 'approved' ? $this->officer : null,
            'approved_at' => $status === 'approved' ? '2026-08-20 10:00:00' : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }
}
