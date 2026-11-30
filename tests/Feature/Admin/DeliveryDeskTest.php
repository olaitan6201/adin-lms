<?php

namespace Tests\Feature\Admin;

use App\Models\AcademicLevel;
use App\Models\AcademicSession;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\Offering;
use App\Models\Programme;
use App\Models\Student;
use App\Models\StudentSession;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class DeliveryDeskTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    private Offering $published;

    private Offering $draft;

    private Offering $withdrawnRoster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
        $this->published = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
        $this->draft = Offering::whereExternalOfferingId('DEMO-CSC101-2026-2')->firstOrFail();
        $this->withdrawnRoster = Offering::whereExternalOfferingId('DEMO-CSC102-2026-1')->firstOrFail();
    }

    public function test_the_desk_reads_the_real_pipeline_and_offering_register(): void
    {
        $this->academicUser('ict_admin');
        $this->get('/admin/delivery')->assertForbidden();

        $this->academicUser();
        LessonProgress::forceCreate([
            'enrolment_id' => $this->published->enrolments()->firstOrFail()->id,
            'module_id' => Module::where('offering_id', $this->published->id)->sole()->id,
            'last_seen' => now(),
            'completed_at' => now(),
        ]);

        $this->get('/admin/delivery')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Delivery')
            ->where('total', 3)
            ->where('roster', null)
            ->where('pipeline.0.state', 'draft')
            ->where('pipeline.0.offerings', 1)
            ->where('pipeline.1.state', 'published')
            ->where('pipeline.1.offerings', 2)
            ->where('pipeline.2.state', 'unpublished')
            ->where('pipeline.2.offerings', 0)
            ->where('pipeline.3.state', 'archived')
            ->where('pipeline.3.offerings', 0)
            ->has('offerings', 3)
            ->where('offerings.0.external', 'DEMO-CSC101-2026-1')
            ->where('offerings.0.code', 'DEMO-CSC101')
            ->where('offerings.0.title', 'Introduction to Computing')
            ->where('offerings.0.term', '2026/27 (demo) · Semester 1')
            ->where('offerings.0.mode', 'blended')
            ->where('offerings.0.instructors', ['Demo Lecturer'])
            ->where('offerings.0.students', 2)
            ->where('offerings.0.sessions', 0)
            ->where('offerings.0.completion', 50)
            ->where('offerings.0.state', 'published')
            ->where('offerings.0.approvedBy', 'Demo Academic Officer')
            ->where('offerings.0.allocated', true)
            ->where('offerings.0.unpublish', "/admin/delivery/{$this->published->id}/unpublish")
            ->where('offerings.1.external', 'DEMO-CSC101-2026-2')
            ->where('offerings.1.state', 'draft')
            ->where('offerings.1.completion', null)
            ->where('offerings.2.students', 1)
            ->where('routes.page', '/admin/delivery')
            ->where('routes.offerings', '/admin/delivery/offerings')
            ->where('routes.options', '/admin/delivery/intake/options')
            ->where('routes.courses', '/admin/delivery/intake/courses')
            ->where('routes.intake', '/admin/delivery/intake')
            ->where('routes.roster', '/admin/delivery/roster')
            ->where('receipt', null)
            ->has('portability', 6)
            ->where('portability.0.format', 'roster-feed')
            ->where('portability.4.format', 'common-cartridge')
            ->where('portability.4.href', null));
    }

    public function test_unpublishing_flows_the_offering_lifecycle_and_stops_at_the_permission(): void
    {
        $this->academicUser('ict_admin');
        $this->post("/admin/delivery/{$this->published->id}/unpublish")->assertForbidden();
        $this->assertSame('published', $this->published->fresh()->status->value);

        $this->academicUser();
        $this->post("/admin/delivery/{$this->draft->id}/unpublish")
            ->assertSessionHasErrors('status');
        $this->assertSame('draft', $this->draft->fresh()->status->value);

        $this->post("/admin/delivery/{$this->published->id}/unpublish")->assertRedirect('/admin/delivery');
        $this->assertSame('unpublished', $this->published->fresh()->status->value);

        $this->post("/admin/delivery/{$this->published->id}/unpublish")->assertSessionHasErrors('status');
        $this->assertSame('unpublished', $this->published->fresh()->status->value);
    }

    public function test_the_roster_tab_reads_enrolments_for_the_selected_offering(): void
    {
        $this->academicUser();
        $this->placeStudentOnAProgramme('DEMO/26/ADA');

        $this->get('/admin/delivery?offering=DEMO-CSC102-2026-1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('roster.offering.id', $this->withdrawnRoster->id)
                ->where('roster.offering.external', 'DEMO-CSC102-2026-1')
                ->where('roster.offering.course', 'DEMO-CSC102 · Programming Fundamentals')
                ->has('roster.rows', 2)
                ->where('roster.rows.0.name', 'Ada Demo')
                ->where('roster.rows.0.matric', 'DEMO/26/ADA')
                ->where('roster.rows.0.programme', 'BSc Computing')
                ->where('roster.rows.0.status', 'registered')
                ->where('roster.rows.1.name', 'Tunde Demo')
                ->where('roster.rows.1.programme', null)
                ->where('roster.rows.1.status', 'withdrawn')
                ->where('roster.metrics.0.0', 'Registered')
                ->where('roster.metrics.0.1', '1')
                ->where('roster.metrics.1.0', 'Withdrawn')
                ->where('roster.metrics.1.1', '1')
                ->where('roster.metrics.2.0', 'Last recorded'));

        // D-04: the same request parameter carries one offering reference at every desk, so the record
        // identifier a lookup may hand back selects the sheet that the external code already selected.
        $this->get('/admin/delivery?offering='.$this->withdrawnRoster->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('roster.offering.external', 'DEMO-CSC102-2026-1'));

        $this->get('/admin/delivery?offering=DEMO-MISSING')->assertNotFound();
    }

    public function test_the_offering_lookup_matches_scoped_rows_and_enforces_the_query_floor(): void
    {
        $this->academicUser();

        $lookup = $this->getJson('/admin/delivery/offerings?q=CSC101');
        $lookup->assertOk()
            ->assertJsonCount(2, 'options')
            ->assertJsonPath('options.0.value', 'DEMO-CSC101-2026-1')
            ->assertJsonPath('options.0.label', 'DEMO-CSC101 · Introduction to Computing');
        $this->assertStringContainsString('no-store', (string) $lookup->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $lookup->headers->get('Cache-Control'));

        $this->getJson('/admin/delivery/offerings?q='.urlencode('Programming'))
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', 'DEMO-CSC102-2026-1');

        $this->getJson('/admin/delivery/offerings?q=C')->assertOk()->assertJsonCount(0, 'options');
        $this->getJson('/admin/delivery/offerings')->assertOk()->assertJsonCount(0, 'options');
        $this->getJson('/admin/delivery/offerings?q='.str_repeat('x', 192))->assertStatus(422);

        $this->academicUser('ict_admin');
        $this->getJson('/admin/delivery/offerings?q=CSC101')->assertForbidden();
    }

    /** The roster names each learner's programme, read from their latest academic session. */
    private function placeStudentOnAProgramme(string $matric): void
    {
        StudentSession::forceCreate([
            'student_id' => Student::where('matric_number', $matric)->sole()->id,
            'session_id' => AcademicSession::whereLabel('2026/27 (demo)')->sole()->id,
            'programme_id' => Programme::whereCode('DEMO-BSC')->sole()->id,
            'level_id' => AcademicLevel::whereLabel('100 (demo)')->sole()->id,
        ]);
    }
}
