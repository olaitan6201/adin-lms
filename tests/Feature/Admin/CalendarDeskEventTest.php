<?php

namespace Tests\Feature\Admin;

use App\Enums\CalendarAuditAction;
use App\Models\AuditLog;
use App\Models\CalendarEvent;
use App\Models\User;
use App\Services\Admin\CalendarDeskPage;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * Calendar desk event recording, exercised through the HTTP boundary: middleware, Form
 * Request, policy, persistence and audit. The two endpoints live in
 * routes/web/admin-calendar.php, which bootstrap/app.php mounts with the other web modules.
 */
final class CalendarDeskEventTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
    }

    public function test_recording_a_date_is_authenticated_and_authorized(): void
    {
        $this->post('/admin/calendar/events', $this->payload())->assertRedirect('/login');

        $desk = $this->academicUser('institutional_admin');
        $this->desk($desk)->assertInertia(fn (Assert $page) => $page
            ->where('create_href', null)
            ->where('reference_href', null));
        $this->post('/admin/calendar/events', $this->payload())->assertForbidden();
        $this->get('/admin/calendar/event-references?q=DEMO')->assertForbidden();

        $operator = $this->academicUser('super_admin');
        $this->desk($operator)->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Calendar')
            ->where('create_href', '/admin/calendar/events')
            ->where('reference_href', '/admin/calendar/event-references')
            ->has('kinds', 3));
    }

    public function test_a_recorded_date_is_persisted_audited_and_returned_by_the_desk(): void
    {
        $recorder = $this->academicUser('super_admin');

        $this->post('/admin/calendar/events', $this->payload([
            'title' => 'Senate extraordinary sitting',
            'time' => '11:00',
            'kind' => 'Deadline',
            'reference' => 'DEMO-CSC101',
        ]))->assertRedirect('/admin/calendar')->assertSessionHasNoErrors();

        $event = CalendarEvent::query()->where('title', 'Senate extraordinary sitting')->sole();
        $this->assertSame($recorder->id, $event->recorded_by);
        $this->assertSame('Deadline', $event->kind->value);
        $this->assertSame('DEMO-CSC101', $event->reference);
        $this->assertSame('11:00', $event->starts_at->timezone(config('app.timezone'))->format('H:i'));

        $audit = AuditLog::query()->where('action', CalendarAuditAction::EventRecorded->value)->sole();
        $this->assertSame($recorder->id, $audit->actor_id);
        $this->assertSame('calendar_events:'.$event->id, $audit->subject_key);
        $this->assertSame('DEMO-CSC101', $audit->details['reference']);

        $this->desk($recorder)->assertInertia(fn (Assert $page) => $page
            ->where('flash', 'Recorded Senate extraordinary sitting on the institution calendar.')
            ->where('events', fn (Collection $events): bool => $events
                ->contains(fn (array $event): bool => $event['title'] === 'Senate extraordinary sitting'
                    && $event['kind'] === 'Deadline'
                    && $event['time'] === '11:00'
                    && $event['course'] === 'DEMO-CSC101'
                    && $event['owner'] === $recorder->full_name)));
    }

    public function test_an_unreferenced_date_is_listed_against_the_institution(): void
    {
        $recorder = $this->academicUser('super_admin');

        $this->post('/admin/calendar/events', $this->payload(['title' => 'Foundation day']))->assertSessionHasNoErrors();
        $event = CalendarEvent::query()->where('title', 'Foundation day')->sole();
        $this->assertNull($event->reference);

        $this->desk($recorder)->assertInertia(fn (Assert $page) => $page
            ->where('events', fn (Collection $events): bool => $events
                ->contains(fn (array $listed): bool => $listed['id'] === $event->id
                    && $listed['course'] === 'Institution'
                    && $listed['kind'] === 'Teaching')));
    }

    public function test_an_invalid_date_is_rejected_without_persisting_anything(): void
    {
        $this->academicUser('super_admin');

        $this->post('/admin/calendar/events', $this->payload([
            'title' => '   ',
            'kind' => 'Retirement',
            'date' => now()->subYear()->toDateString(),
            'time' => '25:00',
            'reference' => 'FROM-MEMORY',
        ]))->assertSessionHasErrors(['title', 'kind', 'date', 'time', 'reference']);

        $this->assertSame(0, CalendarEvent::query()->count());
        $this->assertSame(0, AuditLog::query()->where('action', CalendarAuditAction::EventRecorded->value)->count());
    }

    public function test_each_accepted_write_carries_its_own_audit_row_and_rejects_a_repeat(): void
    {
        $recorder = $this->academicUser('super_admin');
        $first = $this->payload(['title' => 'Matriculation', 'date' => now()->addDays(4)->toDateString()]);

        $this->post('/admin/calendar/events', $first)->assertRedirect('/admin/calendar');
        $this->post('/admin/calendar/events', $this->payload([
            'title' => 'Matriculation',
            'date' => now()->addDays(5)->toDateString(),
        ]))->assertRedirect('/admin/calendar');
        $this->post('/admin/calendar/events', $first)
            ->assertRedirect()
            ->assertSessionHasErrors(['title' => 'That date is already recorded on the institution calendar.']);

        $this->assertSame(2, CalendarEvent::query()->count());
        $this->assertSame(2, AuditLog::query()->where('action', CalendarAuditAction::EventRecorded->value)->count());
        $this->assertSame(
            2,
            AuditLog::query()->where('action', CalendarAuditAction::EventRecorded->value)->where('actor_id', $recorder->id)->count(),
        );
    }

    public function test_the_desk_lists_recorded_dates_in_window_order(): void
    {
        $recorder = $this->academicUser('super_admin');
        $this->post('/admin/calendar/events', $this->payload(['title' => 'Congregation', 'date' => now()->addDays(9)->toDateString()]));
        $this->post('/admin/calendar/events', $this->payload(['title' => 'Estate walk', 'date' => now()->addDays(2)->toDateString()]));
        $recorded = collect($this->pageEvents($this->desk($recorder)))->where('owner', $recorder->full_name)->values();

        $this->assertSame(['Estate walk', 'Congregation'], $recorded->pluck('title')->all());
        $this->assertSame($recorded->pluck('date')->all(), $recorded->pluck('date')->sort()->values()->all());
        $this->assertSame(2, $recorded->count());
    }

    public function test_a_date_stored_outside_the_published_window_is_not_listed(): void
    {
        $recorder = $this->academicUser('super_admin');
        CalendarEvent::factory()->create([
            'title' => 'Archive date',
            'starts_at' => now()->addDays(CalendarDeskPage::LOOKAHEAD_DAYS + 5),
            'recorded_by' => $recorder->id,
        ]);
        $desk = $this->desk($recorder);

        $desk->assertOk();
        $this->assertSame(1, CalendarEvent::query()->where('title', 'Archive date')->count());
        $this->assertNotContains('Archive date', collect($this->pageEvents($desk))->pluck('title')->all());
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Mid-cycle review',
            'date' => now()->toDateString(),
            'time' => '09:00',
            'kind' => 'Teaching',
            'reference' => '',
        ], $overrides);
    }

    private function desk(User $actor): TestResponse
    {
        return $this->actingAs($actor)->get('/admin/calendar');
    }

    /** @return list<array<string, string>> */
    private function pageEvents(TestResponse $response): array
    {
        return $response->viewData('page')['props']['events'];
    }
}
