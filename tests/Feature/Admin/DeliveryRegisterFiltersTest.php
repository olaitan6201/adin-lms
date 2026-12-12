<?php

namespace Tests\Feature\Admin;

use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\User;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * The offering register's server-applied facets. The rows, the pipeline counts, the neighbouring links
 * and the download all narrow together, and a filter may only name a reference the desk itself served.
 */
final class DeliveryRegisterFiltersTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    private Offering $blended;

    private Offering $online;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
        $this->blended = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
        $this->online = Offering::factory()->create([
            'external_offering_id' => 'DEMO-ONLINE-B',
            'curriculum_course_id' => $this->blended->curriculum_course_id,
            'semester_id' => $this->blended->semester_id,
            'section' => 'B',
            'delivery_mode' => 'online',
            'lead_lecturer_id' => Lecturer::factory()->create([
                'user_id' => User::factory()->create(['full_name' => 'Online Lecturer'])->id,
            ])->id,
        ]);
    }

    public function test_each_facet_narrows_the_rows_the_register_lists(): void
    {
        $this->academicUser();

        $this->get('/admin/delivery?q=online')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('total', 1)
            ->has('offerings', 1)
            ->where('offerings.0.external', 'DEMO-ONLINE-B')
            ->where('filters.q', 'online')
            ->where('filters.section', null)
            ->where('transfer.export', '/admin/delivery/export?q=online'));

        // The phrase is answered by the curriculum entry behind the offering, not only its reference.
        $this->get('/admin/delivery?q=Programming')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('total', 1)
            ->where('offerings.0.external', 'DEMO-CSC102-2026-1'));

        $this->get('/admin/delivery?section=B')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('total', 1)
            ->where('offerings.0.section', 'B')
            ->where('filters.section', 'B'));

        $this->get('/admin/delivery?mode=online')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('total', 1)
            ->where('offerings.0.mode', 'online')
            ->where('filters.mode', 'online'));

        $this->get('/admin/delivery?term='.$this->blended->semester_id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('total', 3)
                ->where('filters.term', $this->blended->semester_id)
                ->where('filters.termLabel', '2026/2027: semester 1'));

        $this->get('/admin/delivery?lead='.$this->online->lead_lecturer_id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('total', 1)
                ->where('filters.lead', $this->online->lead_lecturer_id)
                ->where('filters.leadLabel', 'Online Lecturer'));
    }

    /** The cards count the same narrowing as the table, minus the state they are the control for. */
    public function test_the_pipeline_counts_follow_the_facets_without_losing_their_own_state(): void
    {
        $this->academicUser();

        $this->get('/admin/delivery?mode=online')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('total', 1)
            ->where('pipeline.0.offerings', 1)
            ->where('pipeline.1.offerings', 0)
            ->where('pipeline.0.href', '/admin/delivery?mode=online&state=draft')
            ->where('pipeline.1.href', '/admin/delivery?mode=online&state=published'));

        $this->get('/admin/delivery?state=published&mode=online')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('total', 0)
            ->has('offerings', 0)
            ->where('state', 'published')
            ->where('filters.state', 'published')
            ->where('filters.mode', 'online')
            ->where('pipeline.1.active', true)
            ->where('pipeline.1.href', '/admin/delivery?mode=online')
            ->where('transfer.export', '/admin/delivery/export?state=published&mode=online'));
    }

    /** The picked offering and the applied facets survive every link the desk hands out. */
    public function test_the_register_links_keep_the_narrowing_and_the_opened_offering(): void
    {
        $this->academicUser();

        $this->get('/admin/delivery?offering=DEMO-CSC101-2026-1&mode=blended')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('roster.offering.external', 'DEMO-CSC101-2026-1')
                ->where('total', 3)
                ->where('pipeline.0.href', '/admin/delivery?offering=DEMO-CSC101-2026-1&mode=blended&state=draft')
                ->where('transfer.export', '/admin/delivery/export?mode=blended'));
    }

    /** A filter row submits its untouched choices blank, which must read as the whole register. */
    public function test_blank_facets_leave_the_register_whole(): void
    {
        $this->academicUser();

        $this->get('/admin/delivery?state=&q=&term=&section=&mode=&lead=')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('total', 4)
            ->has('offerings', 4)
            ->where('state', null)
            ->where('filters.q', null)
            ->where('filters.state', null)
            ->where('filters.termLabel', null)
            ->where('filters.leadLabel', null)
            ->where('transfer.export', '/admin/delivery/export')
            ->where('pipeline.0.href', '/admin/delivery?state=draft'));
    }

    public function test_the_download_holds_the_same_rows_as_the_filtered_table(): void
    {
        $this->academicUser();

        $online = $this->get('/admin/delivery/export?mode=online')->assertOk()
            ->assertDownload('delivery-offerings-filtered.csv')
            ->streamedContent();
        $this->assertCount(2, $this->csvRows($online));
        $this->assertStringContainsString('DEMO-ONLINE-B', $online);
        $this->assertStringNotContainsString('DEMO-CSC101-2026-1', $online);

        $draft = $this->get('/admin/delivery/export?state=draft')->assertOk()
            ->assertDownload('delivery-offerings-draft.csv')
            ->streamedContent();
        $this->assertCount(3, $this->csvRows($draft));
        $this->assertStringContainsString('DEMO-CSC101-2026-2', $draft);
        $this->assertStringNotContainsString('DEMO-CSC101-2026-1', $draft);

        $combined = $this->get('/admin/delivery/export?state=draft&q=online')->assertOk()
            ->assertDownload('delivery-offerings-draft-filtered.csv')
            ->streamedContent();
        $this->assertCount(2, $this->csvRows($combined));
        $this->assertStringContainsString('DEMO-ONLINE-B', $combined);
    }

    public function test_a_filter_may_only_name_a_reference_the_desk_serves(): void
    {
        $this->academicUser();

        $this->getJson('/admin/delivery?mode=nope')->assertStatus(422);
        $this->getJson('/admin/delivery?section=B9')->assertStatus(422);
        $this->getJson('/admin/delivery?q='.str_repeat('x', 101))->assertStatus(422);
        $this->getJson('/admin/delivery?term=not-a-uuid')->assertStatus(422);
        $this->getJson('/admin/delivery?term='.((string) Str::uuid()))->assertStatus(422);
        $this->getJson('/admin/delivery?lead='.((string) Str::uuid()))->assertStatus(422);
    }

    /** @return list<string> */
    private function csvRows(string $content): array
    {
        return array_values(array_filter(explode("\n", $content), fn (string $line): bool => $line !== ''));
    }
}
