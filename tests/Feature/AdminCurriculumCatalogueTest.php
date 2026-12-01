<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Prerequisite;
use App\Models\ProgrammeLevel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsCoreCompatibilityGraph;
use Tests\TestCase;

final class AdminCurriculumCatalogueTest extends TestCase
{
    use AcademicAccess, BuildsCoreCompatibilityGraph, RefreshDatabase;

    public function test_the_catalogue_carries_the_latest_revision_placement_and_prerequisite(): void
    {
        $this->academicUser('institutional_admin');
        $version = $this->pathwayVersion(CurriculumStatus::Approved);
        $course = Course::factory()->create(['code' => 'ACC302']);
        $this->revision($course, 1, '3.12500000', CurriculumStatus::Approved);
        $this->revision($course, 2, '4.00000000', CurriculumStatus::Draft);
        $assignment = $this->assign($version, $course, 'Year one', 2);
        $required = Course::factory()->create(['code' => 'PRE101']);
        Prerequisite::query()->forceCreate([
            'curriculum_course_id' => $assignment->id,
            'required_course_id' => $required->id,
        ]);

        $this->get(route('admin.curriculum'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('courses', 2)
                ->where('courses.0.code', 'ACC302')
                ->where('courses.0.title', 'ACC302 revision 2')
                ->where('courses.0.units', '4')
                ->where('courses.0.level', 'Year one')
                ->where('courses.0.semester', 2)
                ->where('courses.0.requirement', 'core')
                ->where('courses.0.prerequisite', 'PRE101')
                ->where('courses.0.state', 'draft')
                ->where('courses.1.code', 'PRE101')
                ->where('courses.1.title', null)
                ->where('courses.1.units', null)
                ->where('courses.1.level', null)
                ->where('courses.1.state', null)
                ->etc());
    }

    public function test_an_unplaced_course_reports_no_level_or_prerequisite(): void
    {
        $this->academicUser('super_admin');
        $course = Course::factory()->create(['code' => 'MTH112']);
        $this->revision($course, 1, '4.00000000', CurriculumStatus::Approved);

        $this->get(route('admin.curriculum'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('courses', 1)
                ->where('courses.0.code', $course->code)
                ->where('courses.0.level', null)
                ->where('courses.0.semester', null)
                ->where('courses.0.requirement', null)
                ->where('courses.0.prerequisite', null)
                ->etc());
    }

    public function test_the_desk_forwards_the_catalogue_filters_to_the_read(): void
    {
        $this->academicUser('institutional_admin');
        $version = $this->pathwayVersion(CurriculumStatus::Approved);
        $first = Course::factory()->create(['code' => 'ACC201']);
        $this->revision($first, 1, '3.00000000', CurriculumStatus::Approved);
        $this->assign($version, $first, 'Year one', 1, '100');
        $second = Course::factory()->create(['code' => 'ACC202']);
        $this->revision($second, 1, '3.00000000', CurriculumStatus::Approved);
        $this->assign($version, $second, 'Year two', 2, '200');

        $this->get(route('admin.curriculum', ['level' => 'Year two', 'semester' => 2]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('courses', 1)
                ->where('courses.0.code', 'ACC202')
                ->where('course_filters.level', 'Year two')
                ->where('course_filters.semester', 2)
                ->where('links.export', route('admin.academic-core.export', ['level' => 'Year two', 'semester' => 2], absolute: false))
                ->etc());
    }

    private function revision(Course $course, int $number, string $units, CurriculumStatus $status): void
    {
        DB::table('course_revisions')->insert([
            'id' => (string) Str::uuid7(),
            'course_id' => $course->id,
            'revision_number' => $number,
            'title' => "$course->code revision $number",
            'description' => 'Revision description.',
            'standard_units' => $units,
            'status' => $status->value,
        ]);
    }

    private function assign(Curriculum $version, Course $course, string $label, int $semester, string $code = '100'): CurriculumCourse
    {
        $level = ProgrammeLevel::factory()->create([
            'academic_programme_id' => $version->academic_programme_id,
            'position' => 1,
            'label' => $label,
            'code' => $code,
        ]);
        $revision = DB::table('course_revisions')->where('course_id', $course->id)
            ->orderByDesc('revision_number')->value('id');

        return CurriculumCourse::factory()->create([
            'curriculum_id' => $version->id,
            'course_id' => $course->id,
            'course_revision_id' => $revision,
            'academic_programme_id' => $version->academic_programme_id,
            'programme_level_id' => $level->id,
            'category' => 'core',
            'requirement_mode' => 'individual',
            'credits' => '3.12500000',
            'title' => null,
            'description' => null,
            'level_id' => null,
            'compulsory' => null,
            'semester_position' => $semester,
        ]);
    }
}
