<?php

namespace Tests\Feature\Admin;

use App\Models\CalendarEvent;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * The course reference the calendar desk records a date against: a scoped server-backed
 * lookup plus the submit-time revalidation of whatever value that picker returned. Both
 * endpoints are declared in routes/web/admin-calendar.php, which bootstrap/app.php mounts.
 */
final class CalendarEventReferenceTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
    }

    public function test_the_picker_offers_course_codes_only_to_an_operator(): void
    {
        $this->get('/admin/calendar/event-references?q=DEMO')->assertRedirect('/login');

        $this->academicUser('institutional_admin');
        $this->get('/admin/calendar/event-references?q=DEMO')->assertForbidden();

        $this->academicUser('super_admin');
        $this->get('/admin/calendar/event-references?q=DEMO')
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'private')
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertJsonPath('options.0.value', 'DEMO-CSC101')
            ->assertJsonPath('options.0.label', 'DEMO-CSC101 · Introduction to Computing');
        $this->get('/admin/calendar/event-references?q=d')
            ->assertOk()
            ->assertJsonPath('options', []);
    }

    public function test_a_chosen_reference_is_revalidated_on_submit(): void
    {
        $this->academicUser('super_admin');

        $this->post('/admin/calendar/events', $this->date(['reference' => 'DEMO-9999']))
            ->assertRedirect()
            ->assertSessionHasErrors(['reference' => 'Choose the course from the catalogue list; the desk only records dates against a course it can see.']);
        $this->assertSame(0, CalendarEvent::query()->count());

        $this->post('/admin/calendar/events', $this->date(['reference' => 'DEMO-CSC102']))
            ->assertRedirect('/admin/calendar');
        $this->assertSame('DEMO-CSC102', CalendarEvent::query()->sole()->reference);
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function date(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Calendar reference check',
            'date' => now()->toDateString(),
            'time' => '09:00',
            'kind' => 'Teaching',
            'reference' => '',
        ], $overrides);
    }
}
