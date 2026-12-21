<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsCoreCompatibilityGraph;
use Tests\Support\BuildsLevelAssignments;
use Tests\TestCase;

final class AcademicCoreVersionsTest extends TestCase
{
    use AcademicAccess, BuildsCoreCompatibilityGraph, BuildsLevelAssignments, RefreshDatabase;

    public function test_the_versions_table_carries_exact_units_level_span_and_approval_date(): void
    {
        $this->academicUser('super_admin');
        $version = $this->pathwayVersion(CurriculumStatus::Approved);
        $version->forceFill(['approved_at' => Carbon::parse('2026-10-12 09:00:00', 'UTC')])->save();
        $this->assignToLevel($version, 1, 'Year one', '100');
        $this->assignToLevel($version, 2, 'Year two', '200');
        $programme = $version->academicPathway->programme;
        $specialization = $version->academicPathway->specialization;

        $this->get(route('admin.academic-core'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('curricula.0.id', $version->id)
                ->where('curricula.0.code', $programme->code)
                ->where('curricula.0.programme', $programme->name)
                ->where('curricula.0.pathway', $specialization->name)
                ->where('curricula.0.pathway_code', "{$specialization->department->code}/{$specialization->code}")
                ->where('curricula.0.level', 'Year one–Year two')
                ->where('curricula.0.levels', ['Year one', 'Year two'])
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

    public function test_the_version_drawer_reports_pathway_approval_and_assigned_courses(): void
    {
        $actor = $this->academicUser('super_admin');
        $version = $this->pathwayVersion(CurriculumStatus::Approved);
        $version->forceFill([
            'approved_by' => $actor->id,
            'approved_at' => Carbon::parse('2026-10-12 09:00:00', 'UTC'),
            'framework_revision' => 'Framework 2030',
        ])->save();
        $course = $this->assignToLevel($version, 1, 'Year one', '100');
        $programme = $version->academicPathway->programme;
        $specialization = $version->academicPathway->specialization;

        $this->get(route('admin.academic-core', ['version' => $version->id]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('version.id', $version->id)
                ->where('version.programme', $programme->name)
                ->where('version.programme_code', $programme->code)
                ->where('version.specialisation', $specialization->name)
                ->where('version.specialisation_code', "{$specialization->department->code}/{$specialization->code}")
                ->where('version.department', $specialization->department->name)
                ->where('version.version', 2)
                ->where('version.status', 'approved')
                ->where('version.framework_revision', 'Framework 2030')
                ->where('version.approved', '12 Oct 2026')
                ->where('version.approved_by', $actor->full_name)
                ->where('version.levels', 'Year one')
                ->where('version.units', '3.125')
                ->has('version.courses', 1)
                ->where('version.courses.0.id', $course->id)
                ->where('version.courses.0.code', $course->code)
                ->where('version.courses.0.title', 'Assigned revision')
                ->where('version.courses.0.level', 'Year one')
                ->where('version.courses.0.semester', 1)
                ->where('version.courses.0.category', 'core')
                ->where('version.courses.0.credits', '3.125')
                ->etc());
    }

    public function test_the_versions_filter_pickers_offer_pathway_programmes_and_specialisations(): void
    {
        $this->academicUser('super_admin');
        $version = $this->pathwayVersion(CurriculumStatus::Approved);
        $programme = $version->academicPathway->programme;
        $specialization = $version->academicPathway->specialization;
        $pathwayCode = "{$specialization->department->code}/{$specialization->code}";

        $this->getJson(route('admin.academic-core.programmes', ['q' => $programme->code]))
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $programme->code)
            ->assertJsonPath('options.0.label', $programme->name)
            ->assertJsonPath('options.0.description', $programme->code);

        $this->getJson(route('admin.academic-core.specialisations', ['q' => $specialization->name]))
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $pathwayCode)
            ->assertJsonPath('options.0.label', $specialization->name)
            ->assertJsonPath('options.0.description', $pathwayCode);

        $this->getJson(route('admin.academic-core.programmes', ['q' => mb_substr($programme->code, 0, 1)]))
            ->assertOk()
            ->assertJsonCount(0, 'options');
    }
}
