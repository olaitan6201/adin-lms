<?php

namespace Tests\Feature\Operations;

use App\Enums\RoleCode;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CurriculumCourse;
use App\Models\Offering;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\OperationsAccess;
use Tests\Support\ScopedGrants;
use Tests\TestCase;

/**
 * D-02: the exchange desk searches offerings by their human labels, and the page payload carries a
 * lookup target instead of an offering list whose missing references fell back to raw identifiers.
 */
class CourseExchangeLookupTest extends TestCase
{
    use OperationsAccess, RefreshDatabase, ScopedGrants;

    private ?AcademicSession $session = null;

    private ?Semester $semester = null;

    public function test_offering_lookup_requires_portability_authority(): void
    {
        $this->offering('OFF-400', 'CSC401', 'Compiler Construction');
        $this->actingAs(User::factory()->create())->getJson($this->offerings('CSC401'))->assertForbidden();
        $this->operator(RoleCode::IctAdmin);
        $this->getJson($this->offerings('CSC401'))->assertForbidden();
        $this->operator();
        $this->getJson($this->offerings('CSC401'))->assertOk()->assertJsonCount(1, 'options');
    }

    public function test_offering_lookup_names_the_offering_and_never_shows_an_identifier(): void
    {
        $offering = $this->offering('OFF-401', 'CSC401', 'Compiler Construction');
        $unlinked = $this->offering(null, 'MAT401', 'Numerical Analysis');
        $this->operator();
        $response = $this->getJson($this->offerings('Compiler'));
        $response->assertOk()
            ->assertJsonPath('options.0.value', $offering->id)
            ->assertJsonPath('options.0.label', 'CSC401 · Compiler Construction')
            ->assertJsonPath('options.0.description', '2024/2025 · Semester 1 · Section A · OFF-401 · Draft');
        $this->assertStringNotContainsString(
            $offering->id,
            (string) $response->json('options.0.label').$response->json('options.0.description'),
        );
        $detached = $this->getJson($this->offerings('Numerical'));
        $detached->assertOk()
            ->assertJsonPath('options.0.value', $unlinked->id)
            ->assertJsonPath('options.0.label', 'MAT401 · Numerical Analysis')
            ->assertJsonPath('options.0.description', '2024/2025 · Semester 1 · Section A · Draft');
        $this->assertStringNotContainsString(
            $unlinked->id,
            (string) $detached->json('options.0.label').$detached->json('options.0.description'),
        );
        $this->getJson($this->offerings('CSC4'))->assertOk()->assertJsonCount(1, 'options');
        $this->getJson($this->offerings('O'))->assertOk()->assertExactJson(['options' => []]);
        $this->getJson($this->offerings('%%'))->assertOk()->assertExactJson(['options' => []]);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_searching_by_the_external_reference_finds_the_offering(): void
    {
        $offering = $this->offering('OFF-403', 'BIO403', 'Marine Ecology');
        $this->operator();
        $this->getJson($this->offerings('OFF-403'))
            ->assertOk()
            ->assertJsonPath('options.0.value', $offering->id);
    }

    public function test_a_grant_bound_to_one_offering_reaches_neither_the_lookup_nor_a_transfer(): void
    {
        $offering = $this->offering('OFF-404', 'PHY404', 'Quantum Mechanics');
        $this->granting(RoleCode::Lecturer, $offering);
        $this->getJson($this->offerings('PHY404'))->assertForbidden();
        $this->post('/operations/courses/'.$offering->id.'/import')->assertForbidden();
        $this->get('/operations/courses/'.$offering->id.'/export/native')->assertForbidden();
    }

    public function test_a_transfer_only_accepts_the_identifier_its_own_lookup_supplied(): void
    {
        $offering = $this->offering('OFF-405', 'CSC405', 'Operating Systems');
        $this->operator();
        $this->getJson($this->offerings('CSC405'))->assertOk()->assertJsonPath('options.0.value', $offering->id);
        $this->post('/operations/courses/'.$offering->external_offering_id.'/import')->assertNotFound();
        $this->post('/operations/courses/'.(string) Str::uuid().'/import')->assertNotFound();
        $this->postJson('/operations/courses/'.$offering->id.'/import')->assertUnprocessable()
            ->assertJsonValidationErrors('package');
        $this->actingAs(User::factory()->create())->postJson('/operations/courses/'.$offering->id.'/import')
            ->assertForbidden();
    }

    public function test_exchange_desk_offers_a_lookup_target_instead_of_an_offering_list(): void
    {
        $this->operator();
        $this->withoutVite()->get('/operations/courses')->assertInertia(fn (Page $page) => $page
            ->where('routes.offerings', '/operations/courses/offerings')
            ->missing('offerings')
            ->has('csrf')
            ->has('uploadLimit'));
    }

    private function offerings(string $query): string
    {
        return route('operations.courses.offerings', ['q' => $query], false);
    }

    private function offering(?string $reference, string $code, string $title): Offering
    {
        $course = Course::factory()->create(['code' => $code]);
        $curriculum = CurriculumCourse::factory()->create(['course_id' => $course->id, 'title' => $title]);

        return Offering::factory()->create([
            'external_offering_id' => $reference,
            'curriculum_course_id' => $curriculum->id,
            'semester_id' => $this->semesters()->id,
            'section' => 'A',
        ]);
    }

    /**
     * The two exchange targets in these fixtures teach the same term, so they share one semester row.
     * (session_id, position) is unique, so a fresh semester per target would collide inside one session.
     */
    private function semesters(): Semester
    {
        return $this->semester ??= Semester::factory()->create([
            'session_id' => $this->sessions()->id,
            'position' => 1,
        ]);
    }

    private function sessions(): AcademicSession
    {
        return $this->session ??= AcademicSession::factory()->create(['label' => '2024/2025']);
    }
}
