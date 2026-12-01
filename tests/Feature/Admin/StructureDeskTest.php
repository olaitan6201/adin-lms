<?php

namespace Tests\Feature\Admin;

use App\Models\AcademicLevel;
use App\Models\AcademicPathway;
use App\Models\AcademicProgramme;
use App\Models\AcademicSession;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use App\Models\Semester;
use App\Models\Specialization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * The structure desk shows the four prototype panels.
 *
 * The shared-programme, level, pathway and semester-window panels were merged into the
 * Programme card or folded into the session drawer, so these tests pin the reads and
 * endpoints those surfaces still depend on rather than the markup that was removed.
 */
class StructureDeskTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_the_programme_card_ships_both_registers_for_the_code_keyed_merge(): void
    {
        $this->academicUser();
        $department = Department::factory()->create(['name' => 'Computer Engineering']);
        $legacy = Programme::factory()->create([
            'department_id' => $department->id,
            'code' => 'ECN104',
            'name' => 'Computer Science',
        ]);
        $shared = AcademicProgramme::factory()->create(['code' => $legacy->code, 'name' => $legacy->name]);
        ProgrammeLevel::factory()->create([
            'academic_programme_id' => $shared->id,
            'code' => '300',
            'label' => '300',
            'position' => 3,
        ]);

        $this->get(route('admin.structure'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/LiveStructure')
            ->where('programmes.0.code', $legacy->code)
            ->where('programmes.0.department_id', $department->id)
            ->where('departments.0.name', $department->name)
            ->where('register.programmes.0.code', $shared->code)
            ->where('register.levels.0.academic_programme_id', $shared->id)
            ->where('register.levels.0.label', '300')
            ->missing('actions.programmes'));
    }

    public function test_the_programme_card_totals_only_the_approved_curriculum_credits(): void
    {
        $this->academicUser();
        $department = Department::factory()->create();
        $programme = Programme::factory()->create(['department_id' => $department->id]);
        $draft = Curriculum::factory()->create(['programme_id' => $programme->id, 'version' => 2, 'status' => 'draft']);
        CurriculumCourse::factory()->create(['curriculum_id' => $draft->id, 'credits' => '9.0']);
        $approved = Curriculum::factory()->create(['programme_id' => $programme->id, 'version' => 1, 'status' => 'approved']);
        CurriculumCourse::factory()->create(['curriculum_id' => $approved->id, 'credits' => '3.0']);
        CurriculumCourse::factory()->create(['curriculum_id' => $approved->id, 'credits' => '4.5']);

        $this->get(route('admin.structure'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('programmes.0.units', '7.5'));
    }

    public function test_the_programme_card_still_ships_register_programmes_without_a_department(): void
    {
        $this->academicUser();
        Department::factory()->create();
        $programme = AcademicProgramme::factory()->create(['code' => 'MScDS', 'name' => 'Data Science']);
        ProgrammeLevel::factory()->create(['academic_programme_id' => $programme->id, 'code' => '700', 'label' => '700']);

        $this->get(route('admin.structure'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('programmes', 0)
            ->where('register.programmes.0.id', $programme->id)
            ->missing('register.programmes.0.department_id')
            ->where('register.levels.0.academic_programme_id', $programme->id));
    }

    public function test_the_session_card_ships_the_window_and_every_semester_the_drawer_lists(): void
    {
        $this->academicUser();
        $session = AcademicSession::factory()->create([
            'label' => '2025/2026',
            'starts_on' => '2025-09-01',
            'ends_on' => '2026-07-31',
        ]);
        $first = Semester::factory()->create([
            'session_id' => $session->id,
            'position' => 1,
            'starts_on' => '2025-09-08',
            'ends_on' => '2025-12-20',
        ]);
        $second = Semester::factory()->create([
            'session_id' => $session->id,
            'position' => 2,
            'starts_on' => '2026-01-13',
            'ends_on' => '2026-07-31',
        ]);

        $this->get(route('admin.structure'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sessions.0.id', $session->id)
            ->where('sessions.0.starts_on', '2025-09-01')
            ->where('sessions.0.ends_on', '2026-07-31')
            ->has('semesters', 2)
            ->where('semesters.0.id', $first->id)
            ->where('semesters.0.position', 1)
            ->where('semesters.0.starts_on', '2025-09-08')
            ->where('semesters.1.id', $second->id)
            ->where('semesters.1.session_id', $session->id)
            ->where('actions.sessions', route('admin.structure.store', 'sessions', false)));
    }

    public function test_the_health_card_ships_the_level_range_and_scope_checks(): void
    {
        $this->academicUser();
        Faculty::factory()->create();
        Department::factory()->create(['name' => 'Without a head']);
        AcademicLevel::factory()->create(['label' => '100']);
        AcademicLevel::factory()->create(['label' => '500']);

        $this->get(route('admin.structure'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('levels', 2)
            ->where('levels.0.label', '100')
            ->where('levels.1.label', '500')
            ->where('health.departments_with_active_hod', 0)
            ->where('health.programmes_with_approved_curriculum', 0)
            ->whereNull('student_count_session'));
    }

    public function test_the_payload_stops_at_the_records_the_desk_renders(): void
    {
        $this->academicUser();
        $department = Department::factory()->create();
        $programme = AcademicProgramme::factory()->create();
        ProgrammeLevel::factory()->create(['academic_programme_id' => $programme->id]);
        Specialization::factory()->create(['department_id' => $department->id]);
        AcademicPathway::factory()->create([
            'academic_programme_id' => $programme->id,
            'specialization_id' => Specialization::query()->sole()->id,
        ]);

        $this->get(route('admin.structure'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/LiveStructure')
            ->has('register', fn (AssertableInertia $register) => $register
                ->has('programmes', 1)
                ->has('levels', 1)
                ->missing('specializations')
                ->missing('pathways')
                ->missing('actions')
                ->missing('programmes.0.revision')
                ->missing('programmes.0.revision_number')
                ->missing('levels.0.code')
                ->missing('levels.0.position')
                ->missing('levels.0.revision'))
            ->has('actions', fn (AssertableInertia $actions) => $actions
                ->has('sessions')
                ->missing('faculties')
                ->missing('departments')
                ->missing('programmes')
                ->missing('levels')
                ->missing('semesters'))
            ->where('actions.sessions', route('admin.structure.store', 'sessions', false))
            ->missing('import')
            ->missing('registerImport'));
    }

    public function test_the_desk_still_writes_the_calendar_the_drawer_reads(): void
    {
        $this->academicUser();
        $session = AcademicSession::factory()->create(['label' => '2025/2026']);

        $this->patch(route('admin.structure.update', ['sessions', $session->id]), [
            'label' => '2025/2026',
            'starts_on' => '2025-08-01',
            'ends_on' => '2026-06-30',
        ])->assertRedirectToRoute('admin.structure');

        $this->get(route('admin.structure'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sessions.0.starts_on', '2025-08-01')
            ->where('sessions.0.ends_on', '2026-06-30'));
    }
}
