<?php

namespace Tests\Support;

use App\Models\Course;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\ProgrammeLevel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait BuildsLevelAssignments
{
    /**
     * An approved revision assigned to one named programme level of the version's programme.
     */
    private function assignToLevel(
        Curriculum $version,
        int $position,
        string $label,
        string $code,
        int $semester = 1,
        string $category = 'core',
    ): Course {
        $level = ProgrammeLevel::factory()->create([
            'academic_programme_id' => $version->academic_programme_id,
            'position' => $position,
            'label' => $label,
            'code' => $code,
        ]);
        $course = Course::factory()->create();
        $revision = (string) Str::uuid7();
        DB::table('course_revisions')->insert([
            'id' => $revision,
            'course_id' => $course->id,
            'revision_number' => 1,
            'title' => 'Assigned revision',
            'description' => 'Assigned revision description.',
            'standard_units' => '3.12500000',
        ]);
        CurriculumCourse::factory()->create([
            'curriculum_id' => $version->id,
            'course_id' => $course->id,
            'course_revision_id' => $revision,
            'academic_programme_id' => $version->academic_programme_id,
            'programme_level_id' => $level->id,
            'category' => $category,
            'requirement_mode' => 'individual',
            'credits' => '3.12500000',
            'semester_position' => $semester,
            'title' => null,
            'description' => null,
            'level_id' => null,
            'compulsory' => null,
        ]);

        return $course;
    }
}
