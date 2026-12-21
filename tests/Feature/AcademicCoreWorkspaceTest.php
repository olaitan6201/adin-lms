<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\AcademicPathway;
use App\Models\Course;
use App\Models\Curriculum;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsCoreCompatibilityGraph;
use Tests\Support\BuildsLevelAssignments;
use Tests\TestCase;

final class AcademicCoreWorkspaceTest extends TestCase
{
    use AcademicAccess, BuildsCoreCompatibilityGraph, BuildsLevelAssignments, RefreshDatabase;

    public function test_admin_workspace_has_real_empty_state_and_actor_permissions(): void
    {
        $this->academicUser();

        $this->get(route('admin.academic-core'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/AcademicCore')
                ->where('courses', [])
                ->where('course_total', 0)
                ->where('course_pagination.previous', null)
                ->where('course_pagination.next', null)
                ->where('course_pagination.current', 1)
                ->where('course_pagination.last', 1)
                ->where('course_pagination.from', null)
                ->where('course_pagination.to', null)
                ->where('curricula', [])
                ->where('course', null)
                ->where('version', null)
                ->where('course_filters.q', null)
                ->where('course_filter_options.semesters', [])
                ->where('links.export', route('admin.academic-core.export', absolute: false))
                ->where('links.legacyCatalogue', route('academics.curriculum.show', absolute: false))
                ->etc());
    }

    public function test_workspace_lists_only_pathway_versions(): void
    {
        $this->academicUser('quality_assurance_officer');
        Curriculum::factory()->create();
        $pathway = AcademicPathway::factory()->create();
        $version = Curriculum::factory()->create([
            'academic_pathway_id' => $pathway->id,
            'academic_programme_id' => $pathway->academic_programme_id,
            'status' => CurriculumStatus::Approved,
        ]);
        $course = Course::factory()->create();

        $this->get(route('admin.academic-core', ['course' => $course->id]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('curricula', 1)
                ->where('curricula.0.id', $version->id)
                ->where('course.id', $course->id)
                ->where('course.name', $course->code)
                ->where('course.revision', null)
                ->where('course.definition.code', $course->code)
                ->etc());
    }

    public function test_catalogue_pages_and_reports_previous_and_next_links(): void
    {
        $this->academicUser('super_admin');
        Course::factory()->count(26)->create();

        $this->get(route('admin.academic-core', ['course_page' => 2]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('courses', 1)
                ->where('course_total', 26)
                ->where('course_pagination.previous', route('admin.academic-core', ['section' => 'catalogue', 'course_page' => 1], false))
                ->where('course_pagination.next', null)
                ->where('course_pagination.current', 2)
                ->where('course_pagination.last', 2)
                ->where('course_pagination.from', 26)
                ->where('course_pagination.to', 26)
                ->etc());
    }

    public function test_a_course_link_opens_the_catalogue_page_that_holds_the_course(): void
    {
        $this->academicUser('super_admin');

        foreach (range(1, 25) as $number) {
            Course::factory()->create(['code' => sprintf('AAA%03d', $number)]);
        }

        $target = Course::factory()->create(['code' => 'ZZZ999']);

        $this->get(route('admin.academic-core', ['course' => $target->id]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('course.id', $target->id)
                ->where('course_pagination.current', 2)
                ->has('courses', 1)
                ->where('courses.0.id', $target->id)
                ->etc());
    }

    public function test_workspace_denies_actors_without_institutional_curriculum_permission(): void
    {
        $this->getJson(route('admin.academic-core'))->assertUnauthorized();
        $this->academicUser('ict_admin');

        $this->get(route('admin.academic-core'))->assertForbidden();
    }

    public function test_catalogue_filters_match_the_newest_placement_of_each_course(): void
    {
        $this->academicUser('super_admin');
        $core = $this->pathwayVersion(CurriculumStatus::Approved);
        $coreCourse = $this->assignToLevel($core, 1, 'Year one', '100', 1, 'core');
        $elective = $this->pathwayVersion(CurriculumStatus::Approved);
        $electiveCourse = $this->assignToLevel($elective, 2, 'Year two', '200', 2, 'elective');

        $this->get(route('admin.academic-core', ['q' => $coreCourse->code]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('courses', 1)
                ->where('course_total', 1)
                ->where('courses.0.code', $coreCourse->code)
                ->where('course_filter_options.levels', ['Year one', 'Year two'])
                ->where('course_filter_options.semesters', [1, 2])
                ->etc());

        $this->get(route('admin.academic-core', ['course' => $coreCourse->id, 'q' => 'does-not-match']))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('courses', 0)
                ->where('course.definition.level', 'Year one')
                ->where('course.definition.semester', 1)
                ->where('course.definition.requirement', 'core')->etc());

        $this->get(route('admin.academic-core', ['level' => 'Year two']))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('courses', 1)
                ->where('courses.0.code', $electiveCourse->code)
                ->etc());

        $this->get(route('admin.academic-core', ['requirement' => 'elective']))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('courses', 1)
                ->where('courses.0.code', $electiveCourse->code)
                ->etc());
    }
}
