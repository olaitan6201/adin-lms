<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\AcademicLevel;
use App\Models\Course;
use App\Models\CourseOutcome;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class AdminCourseDefinitionTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_the_catalogue_shows_the_entry_definition(): void
    {
        $this->academicUser('institutional_admin');
        $version = $this->version(CurriculumStatus::Draft);
        $entry = $this->entry($version, '300');

        $this->get(route('admin.curriculum'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('courses.0.code', 'ACC302')
                ->where('courses.0.title', 'Intermediate Financial Accounting')
                ->where('courses.0.units', '3')
                ->where('courses.0.level', '300')
                ->where('courses.0.semester', 1)
                ->where('courses.0.requirement', 'core')
                ->where('courses.0.state', 'draft')
                ->where('courses.0.description', 'Preparation and interpretation of financial statements.')
                ->where('courses.0.learning_outcomes', ['Apply the accounting equation.'])
                ->where('courses.0.prerequisite', null)
                ->where('courses.0.prerequisite_names', [])
                ->where('courses.0.editable', true)
                ->etc());
    }

    public function test_a_draft_entry_definition_saves_and_reports_the_flash(): void
    {
        $this->academicUser('institutional_admin');
        $version = $this->version(CurriculumStatus::Draft);
        $entry = $this->entry($version, '300');
        $level = AcademicLevel::factory()->create(['label' => '400']);

        $this->patch(route('admin.academic-core.definitions.update', $entry->id), [
            'credits' => '4.5',
            'description' => 'Updated description.',
            'level_id' => $level->id,
            'semester_position' => 2,
        ])->assertRedirectContains('course='.$entry->course_id)
            ->assertSessionHas('status', 'Course definition saved.');

        $this->assertDatabaseHas('curriculum_courses', [
            'id' => $entry->id,
            'credits' => '4.50000000',
            'description' => 'Updated description.',
            'level_id' => $level->id,
            'semester_position' => 2,
            'outline' => 'Original outline.',
        ]);
    }

    public function test_an_approved_entry_definition_cannot_be_changed(): void
    {
        $this->academicUser('institutional_admin');
        $version = $this->version(CurriculumStatus::Approved);
        $entry = $this->entry($version, '300');

        $this->patch(route('admin.academic-core.definitions.update', $entry->id), [
            'credits' => '4',
            'description' => 'Updated description.',
            'level_id' => $entry->level_id,
            'semester_position' => 2,
        ])->assertSessionHasErrors('status');

        $this->assertDatabaseHas('curriculum_courses', [
            'id' => $entry->id,
            'credits' => '3.00000000',
        ]);
    }

    private function version(CurriculumStatus $status): Curriculum
    {
        return Curriculum::factory()->create(['status' => $status, 'version' => 1]);
    }

    private function entry(Curriculum $version, string $level): CurriculumCourse
    {
        $entry = CurriculumCourse::factory()->create([
            'curriculum_id' => $version->id,
            'course_id' => Course::factory()->create(['code' => 'ACC302'])->id,
            'title' => 'Intermediate Financial Accounting',
            'description' => 'Preparation and interpretation of financial statements.',
            'outline' => 'Original outline.',
            'credits' => '3.00000000',
            'level_id' => AcademicLevel::factory()->create(['label' => $level])->id,
            'semester_position' => 1,
            'compulsory' => true,
        ]);
        CourseOutcome::query()->forceCreate([
            'curriculum_course_id' => $entry->id,
            'statement' => 'Apply the accounting equation.',
        ]);

        return $entry;
    }
}
