<?php

namespace Tests\Feature\Admin;

use App\Models\Offering;
use App\Models\Student;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * The staff course catalogue: a read of the delivery register for the roles that hold the institutional
 * record gate. The desk lists the same rows the delivery desks serve, hands out only the destinations the
 * viewer may open, and refuses both the page and the rail entry to everyone else.
 */
final class CourseCatalogueTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    /** The row keys that point at a delivery write or a desk the QA reader is refused. */
    private const REFUSED_LINKS = ['publish', 'unpublish', 'allocation', 'classroom', 'content', 'overview'];

    private Offering $published;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
        $this->published = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
    }

    public function test_an_academic_record_reader_browses_the_registered_offerings(): void
    {
        $this->academicUser('quality_assurance_officer');

        $this->get('/admin/courses')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Courses')
            ->has('offerings', Offering::count())
            ->where('total', Offering::count())
            ->where('offerings.0.external', 'DEMO-CSC101-2026-1')
            ->where('offerings.0.title', 'Introduction to Computing')
            ->where('routes.page', '/admin/courses')
            ->where('routes.lecturers', null)
            ->has('choices.terms')
            ->has('choices.modes')
            ->has('choices.sections')
            ->has('filters')
            ->has('pagination'));
    }

    /**
     * The register decoration carries the whole affordance set because the delivery desk needs it. The
     * catalogue reader who holds neither the delivery write nor the content read is given no such link,
     * so the desk can never offer a destination that would answer 403.
     */
    public function test_a_reader_without_the_delivery_write_is_handed_no_desk_link(): void
    {
        $this->academicUser('quality_assurance_officer');

        $this->get('/admin/courses')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('offerings', fn (Collection $rows): bool => $this->carriesNoneOf($rows->all())));
    }

    /** A delivery manager keeps the links their own desk acts on, and the roster lookup behind the facet. */
    public function test_a_delivery_manager_receives_the_links_their_desk_acts_on(): void
    {
        $this->academicUser('institutional_admin');

        $this->get('/admin/courses')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('routes.lecturers', '/admin/delivery/lecturers')
            ->where('offerings', function (Collection $rows): bool {
                $row = $rows->firstWhere('external', 'DEMO-CSC101-2026-1');

                return $row !== null && $this->carriesEveryDesk($row);
            }));
    }

    /** Every narrowing link is a catalogue URL: a browse never lands back on the delivery desk. */
    public function test_the_register_links_narrow_the_catalogue(): void
    {
        $this->academicUser('quality_assurance_officer');

        $this->get('/admin/courses?mode=blended')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('total', 3)
            ->where('filters.mode', 'blended')
            ->where('pipeline.0.href', '/admin/courses?mode=blended&state=draft')
            ->where('pipeline.1.href', '/admin/courses?mode=blended&state=published'));

        // A narrowing that matches nothing leaves the table empty rather than silently whole.
        $this->get('/admin/courses?state=published&mode=online')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('total', 0)
            ->has('offerings', 0)
            ->where('state', 'published')
            ->where('filters.state', 'published'));
    }

    public function test_a_facet_may_only_name_a_reference_this_institution_has(): void
    {
        $this->academicUser('quality_assurance_officer');

        $this->getJson('/admin/courses?term='.((string) Str::uuid()))->assertStatus(422);
        $this->getJson('/admin/courses?term=not-a-uuid')->assertStatus(422);
        $this->getJson('/admin/courses?mode=nope')->assertStatus(422);
        $this->getJson('/admin/courses?section=B9')->assertStatus(422);
        $this->getJson('/admin/courses?lead='.((string) Str::uuid()))->assertStatus(422);
        $this->getJson('/admin/courses?offering_page=0')->assertStatus(422);

        $this->get('/admin/courses?term='.$this->published->semester_id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('filters.term', $this->published->semester_id)
            ->where('filters.termLabel', '2026/2027: semester 1'));
    }

    public function test_staff_without_the_institutional_record_gate_are_refused(): void
    {
        // IctAdmin works in the admin portal but holds neither curriculum nor compliance read.
        $this->academicUser('ict_admin');
        $this->get('/admin/courses')->assertForbidden();

        $this->academicUser('examination_officer');
        $this->get('/admin/courses')->assertForbidden();
    }

    public function test_a_learner_is_never_offered_the_catalogue_and_cannot_open_it(): void
    {
        $user = $this->academicUser('student');
        Student::factory()->for($user)->create();

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where(
            'academicLinks',
            fn ($links): bool => $links->firstWhere('href', '/admin/courses') === null
                && ! $links->contains(fn (array $link): bool => ($link['label'] ?? '') === 'Course catalogue'),
        ));
        $this->get('/admin/courses')->assertForbidden();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function carriesNoneOf(array $rows): bool
    {
        foreach ($rows as $row) {
            foreach (self::REFUSED_LINKS as $key) {
                if (array_key_exists($key, $row)) {
                    return false;
                }
            }
        }

        return $rows !== [];
    }

    /** @param array<string, mixed> $row */
    private function carriesEveryDesk(array $row): bool
    {
        $id = $row['id'];

        return array_key_exists('publish', $row)
            && $row['unpublish'] === "/admin/delivery/{$id}/unpublish"
            && $row['allocation'] === "/admin/delivery/{$id}/allocations"
            && $row['content'] === "/admin/content/{$id}"
            && $row['classroom'] === "/admin/classroom/{$id}"
            && str_starts_with((string) $row['overview'], '/admin/course/');
    }
}
