<?php

namespace Database\Seeders;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Shared writer for the demo pathway versions: numbers each plan after the
 * programme's existing versions and seeds its courses as complete placements.
 */
trait SeedsCurriculumPathways
{
    private ?string $officer = null;

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: string, 4: list<array{0: string, 1: string, 2: string, 3: string, 4: int, 5: int}>}>  $versions
     */
    private function seedPathways(array $versions, string $marker): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The prototype campus is for the local demo database only.');
        }

        $this->call(DemoCurriculumPlacementSeeder::class);

        if (DB::table('specializations')->where('code', $marker)->exists()) {
            return;
        }

        $this->officer = DB::table('users')->where('email', 'officer@demo.example.test')->value('id');

        DB::transaction(function () use ($versions): void {
            foreach ($versions as [$programme, $specialisation, $name, $status, $courses]) {
                $this->pathwayVersion($programme, $specialisation, $name, $status, $courses);
            }
        });
    }

    /** @param  list<array{0: string, 1: string, 2: string, 3: string, 4: int, 5: int}>  $courses */
    private function pathwayVersion(string $code, string $specialisation, string $name, string $status, array $courses): void
    {
        $programme = DB::table('programmes')->where('code', $code)->first(['id', 'department_id']);
        $academic = (string) DB::table('academic_programmes')->where('code', $code)->value('id');

        if ($programme === null || $academic === '') {
            return;
        }

        $track = $this->specialisation($programme->department_id, $specialisation, $name);
        $pathway = (string) (DB::table('academic_pathways')
            ->where('specialization_id', $track)
            ->where('academic_programme_id', $academic)
            ->value('id')
            ?? $this->insert('academic_pathways', [
                'specialization_id' => $track,
                'academic_programme_id' => $academic,
            ]));
        $version = ((int) DB::table('curricula')->where('programme_id', $programme->id)->max('version')) + 1;
        $curriculum = $this->insert('curricula', [
            'programme_id' => $programme->id,
            'academic_programme_id' => $academic,
            'academic_pathway_id' => $pathway,
            'version' => $version,
            'status' => $status,
            'approved_by' => $status === 'approved' ? $this->officer : null,
            'approved_at' => $status === 'approved' ? '2026-08-20 10:00:00' : null,
        ]);

        foreach ($courses as [$courseCode, $title, $category, $level, $semester, $credits]) {
            $this->placement($curriculum, $programme, $academic, $courseCode, $title, $category, $level, $semester, $credits, $status);
        }
    }

    private function specialisation(string $department, string $code, string $name): string
    {
        return (string) (DB::table('specializations')
            ->where('department_id', $department)
            ->where('code', $code)
            ->value('id')
            ?? $this->insert('specializations', [
                'department_id' => $department,
                'code' => $code,
                'name' => $name,
            ]));
    }

    private function placement(
        string $curriculum,
        object $programme,
        string $academic,
        string $code,
        string $title,
        string $category,
        string $level,
        int $semester,
        int $credits,
        string $status,
    ): void {
        $programmeLevel = DB::table('programme_levels')
            ->where('academic_programme_id', $academic)
            ->where('code', $level)
            ->value('id');

        if ($programmeLevel === null) {
            return;
        }

        $description = "Semester {$semester} study in {$title}.";
        $course = $this->insert('courses', [
            'department_id' => $programme->department_id,
            'code' => $code,
        ]);
        $revision = $this->insert('course_revisions', [
            'course_id' => $course,
            'revision_number' => 1,
            'title' => $title,
            'description' => $description,
            'standard_units' => $credits,
            'status' => $status,
            'approved_by' => $status === 'approved' ? $this->officer : null,
            'approved_at' => $status === 'approved' ? '2026-08-20 10:00:00' : null,
        ]);
        $this->insert('curriculum_courses', [
            'curriculum_id' => $curriculum,
            'course_id' => $course,
            'title' => $title,
            'description' => $description,
            'credits' => $credits,
            'level_id' => DB::table('academic_levels')->where('label', $level)->value('id'),
            'semester_position' => $semester,
            'compulsory' => $category === 'core',
            'course_revision_id' => $revision,
            'academic_programme_id' => $academic,
            'programme_level_id' => $programmeLevel,
            'category' => $category,
            'requirement_mode' => $category === 'elective' ? 'choice' : 'individual',
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function insert(string $table, array $attributes): string
    {
        $id = (string) Str::uuid7();
        DB::table($table)->insert(['id' => $id] + $attributes + ['created_at' => now(), 'updated_at' => now()]);

        return $id;
    }
}
