<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\AcademicPathway;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\ProgrammeLevel;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsCoreCompatibilityGraph;
use Tests\TestCase;

final class AcademicCoreWorkspaceTest extends TestCase
{
    use AcademicAccess, BuildsCoreCompatibilityGraph, RefreshDatabase;

    public function test_admin_workspace_has_real_empty_state_and_actor_permissions(): void
    {
        $this->academicUser();

        $this->get(route('admin.academic-core'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/AcademicCore')
                ->where('edit', true)
                ->where('approve', false)
                ->where('courses', [])
                ->where('curricula', [])
                ->where('course', null)
                ->where('curriculum', null)
                ->where('actions.revisionStore', null)
                ->where('links.legacyCatalogue', route('academics.curriculum.show', absolute: false))
                ->etc());
    }

    public function test_workspace_lists_only_pathway_versions_and_never_opens_legacy_as_a_pathway(): void
    {
        $this->academicUser('quality_assurance_officer');
        $legacy = Curriculum::factory()->create();
        $pathway = AcademicPathway::factory()->create();
        $version = Curriculum::factory()->create([
            'academic_pathway_id' => $pathway->id,
            'academic_programme_id' => $pathway->academic_programme_id,
            'status' => CurriculumStatus::Approved,
        ]);
        $course = Course::factory()->create();

        $this->get(route('admin.academic-core', ['curriculum' => $version->id, 'course' => $course->id]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('edit', false)
                ->where('approve', false)
                ->has('curricula', 1)
                ->where('curricula.0.id', $version->id)
                ->where('curriculum.id', $version->id)
                ->where('curriculum.status', 'approved')
                ->where('course.id', $course->id)
                ->where('course.revisions', [])
                ->etc());
        $this->get(route('admin.academic-core', ['curriculum' => $legacy->id]))->assertNotFound();
    }

    public function test_workspace_denies_actors_without_institutional_curriculum_permission(): void
    {
        $this->getJson(route('admin.academic-core'))->assertUnauthorized();
        $this->academicUser('ict_admin');

        $this->get(route('admin.academic-core'))->assertForbidden();
    }

    public function test_the_versions_table_carries_exact_units_level_span_and_approval_date(): void
    {
        $this->academicUser('super_admin');
        $version = $this->pathwayVersion(CurriculumStatus::Approved);
        $version->forceFill(['approved_at' => Carbon::parse('2026-10-12 09:00:00', 'UTC')])->save();
        $this->assignToLevel($version, 1, 'Year one', '100');
        $this->assignToLevel($version, 2, 'Year two', '200');
        $programme = $version->academicPathway->programme;

        $this->get(route('admin.academic-core'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('curricula.0.id', $version->id)
                ->where('curricula.0.code', $programme->code)
                ->where('curricula.0.programme', $programme->name)
                ->where('curricula.0.level', 'Year one–Year two')
                ->where('curricula.0.units', '6.25')
                ->where('curricula.0.version', 2)
                ->where('curricula.0.status', 'approved')
                ->where('curricula.0.approved', '12 Oct 2026')
                ->etc());
    }

    public function test_a_version_without_assignments_reports_no_level_and_no_units(): void
    {
        $this->academicUser('super_admin');
        $version = $this->pathwayVersion(CurriculumStatus::Draft);

        $this->get(route('admin.academic-core'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('curricula.0.id', $version->id)
                ->where('curricula.0.level', 'Not assigned')
                ->where('curricula.0.units', '0')
                ->where('curricula.0.approved', null)
                ->etc());
    }

    /**
     * An approved revision assigned to one named programme level of the version's programme.
     */
    private function assignToLevel(Curriculum $version, int $position, string $label, string $code): void
    {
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
            'category' => 'core',
            'requirement_mode' => 'individual',
            'credits' => '3.12500000',
            'title' => null,
            'description' => null,
            'level_id' => null,
            'compulsory' => null,
        ]);
    }
}
