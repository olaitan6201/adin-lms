<?php

namespace Tests\Feature\Admin;

use App\Models\AcademicLevel;
use App\Models\AcademicSession;
use App\Models\AllocationRequest;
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
            ->where('offerings.0.term', '2026/2027 · Semester 1')
            ->where('offerings.0.mode', 'blended')
            ->where('offerings.0.instructors', ['Demo Lecturer'])
            ->where('offerings.0.lead.name', 'Demo Lecturer')
            ->has('offerings.0.assistants', 0)
            ->where('offerings.0.lessons', 1)
            ->where('offerings.0.copied', false)
            ->where('offerings.0.allocation', "/admin/delivery/{$this->published->id}/allocations")
            ->where('offerings.0.content', "/admin/content/{$this->published->id}")
            ->where('offerings.0.classroom', "/admin/classroom/{$this->published->id}")
            ->where('offerings.0.overview', "/admin/course/{$this->published->curriculumCourse->course_id}")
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
            ->whereNull('offerings.1.lead')
            ->where('offerings.1.copied', false)
            ->where('offerings.2.students', 1)
            ->where('routes.page', '/admin/delivery')
            ->where('routes.offerings', '/admin/delivery/offerings')
            ->where('routes.courses', '/admin/delivery/intake/courses')
            ->where('routes.lecturers', '/admin/delivery/lecturers')
            ->where('routes.intake', '/admin/delivery/intake')
            ->where('routes.roster', '/admin/delivery/roster')
            ->where('choices.terms.0.label', '2026/2027: semester 2')
            ->where('choices.modes', ['online', 'blended', 'face-to-face'])
            ->where('choices.sections.0', 'A')
            ->where('choices.sections.25', 'Z')
            ->where('receipt', null)
            ->where('transfer.export', '/admin/delivery/export')
            ->where('transfer.template', '/admin/delivery/roster/template'));
    }

    /** A register shorter than one page still states the window so the table never claims a second page. */
    public function test_the_register_pages_from_the_first_row_of_the_window(): void
    {
        $this->academicUser();
        $this->seedExtraOfferings(23);

        $this->get('/admin/delivery')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('total', 26)
            ->has('offerings', 25)
            ->where('pagination.current', 1)
            ->where('pagination.last', 2)
            ->where('pagination.from', 1)
            ->where('pagination.to', 25)
            ->where('pagination.previous', null)
            ->where('pagination.next', '/admin/delivery?offering_page=2'));

        $this->get('/admin/delivery?offering_page=2')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('total', 26)
            ->has('offerings', 1)
            ->where('pagination.current', 2)
            ->where('pagination.last', 2)
            ->where('pagination.from', 26)
            ->where('pagination.to', 26)
            ->where('pagination.previous', '/admin/delivery?offering_page=1')
            ->where('pagination.next', null));

        $this->getJson('/admin/delivery?offering_page=0')->assertStatus(422);
    }

    /** The pipeline card narrows the rows the server pages, so the badge matches the filtered state. */
    public function test_a_pipeline_card_narrows_the_paged_register_and_links_back(): void
    {
        $this->academicUser();

        $this->get('/admin/delivery?state=published')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('state', 'published')
            ->where('total', 2)
            ->has('offerings', 2)
            ->where('offerings.0.state', 'published')
            ->where('offerings.1.state', 'published')
            ->where('pagination.previous', null)
            ->where('pagination.next', null)
            ->where('pipeline.1.active', true)
            ->where('pipeline.1.href', '/admin/delivery')
            ->where('pipeline.0.active', false)
            ->where('pipeline.0.href', '/admin/delivery?state=draft'));

        $this->getJson('/admin/delivery?state=nope')->assertStatus(422);
    }

    /** The download is the register as the desk lists it, every page of it, not the visible window. */
    public function test_the_register_download_exports_every_page_of_the_applied_filter(): void
    {
        $this->academicUser('ict_admin');
        $this->get('/admin/delivery/export')->assertForbidden();

        $this->academicUser();
        Offering::factory()->create(['external_offering_id' => '=EVIL-1']);
        $this->seedExtraOfferings(23);

        $content = $this->get('/admin/delivery/export')->assertOk()
            ->assertDownload('delivery-offerings.csv')
            ->streamedContent();
        $lines = $this->csvRows($content);

        $this->assertSame(
            ['External reference', 'Course code', 'Course title', 'Term', 'Section', 'Mode', 'Instructors', 'Students', 'Completion (%)', 'State'],
            str_getcsv($lines[0]),
        );
        $this->assertCount(28, $lines);
        $this->assertStringContainsString('DEMO-CSC101-2026-1', $content);
        $this->assertStringEndsWith('Published', (string) collect($lines)
            ->first(fn (string $line): bool => str_contains($line, 'DEMO-CSC101-2026-1')));
        $this->assertStringContainsString("'=EVIL-1", $content);

        $published = $this->get('/admin/delivery/export?state=published')->assertOk()
            ->assertDownload('delivery-offerings-published.csv')
            ->streamedContent();
        $this->assertCount(3, $this->csvRows($published));
        $this->assertStringNotContainsString('DEMO-CSC101-2026-2', $published);

        $this->getJson('/admin/delivery/export?state=nope')->assertStatus(422);
    }

    /** The template is the header the desk's importer parses, so no one retypes the feed columns. */
    public function test_the_desk_hands_out_the_feed_template_the_import_parses(): void
    {
        $this->academicUser('ict_admin');
        $this->get('/admin/delivery/roster/template')->assertForbidden();

        $this->academicUser();
        $template = $this->get('/admin/delivery/roster/template')->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertSame("student_id,status,revision\n", $template->getContent());

        $this->get('/admin/delivery?state=published')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('transfer.export', '/admin/delivery/export?state=published')
            ->where('transfer.template', '/admin/delivery/roster/template'));
    }

    /** The courses lecturers asked for are read on the desk the academic office works from. */
    public function test_the_desk_lists_the_allocation_requests_lecturers_filed(): void
    {
        $this->academicUser();
        $lecturer = $this->published->allocations()->firstOrFail()->lecturer;
        AllocationRequest::create([
            'lecturer_id' => $lecturer->id,
            'offering_id' => $this->draft->id,
            'note' => 'Happy to take this on.',
        ]);

        $this->get('/admin/delivery')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('allocationRequests', 1)
            ->where('allocationRequests.0.lecturer', 'Demo Lecturer')
            ->where('allocationRequests.0.course', 'DEMO-CSC101 · Introduction to Computing')
            ->where('allocationRequests.0.note', 'Happy to take this on.'));
    }

    /** @return list<string> */
    private function csvRows(string $content): array
    {
        return array_values(array_filter(explode("\n", $content), fn (string $line): bool => $line !== ''));
    }

    private function seedExtraOfferings(int $count): void
    {
        Offering::factory()->count($count)->create([
            'curriculum_course_id' => $this->published->curriculum_course_id,
            'semester_id' => $this->published->semester_id,
        ]);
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
            'session_id' => AcademicSession::whereLabel('2026/2027')->sole()->id,
            'programme_id' => Programme::whereCode('DEMO-BSC')->sole()->id,
            'level_id' => AcademicLevel::whereLabel('100')->sole()->id,
        ]);
    }
}
