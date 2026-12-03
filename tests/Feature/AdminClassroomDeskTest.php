<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\Offering;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class AdminClassroomDeskTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    private Offering $offering;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
        $this->offering = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
        $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00', config('app.timezone')));
    }

    public function test_the_desk_reads_sessions_with_their_offering_context(): void
    {
        $this->academicUser();
        $this->schedule('Week 3 seminar');

        $this->get('/admin/classroom')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Classroom')
            ->has('sessions', 1)
            ->where('sessions.0.title', 'Week 3 seminar')
            ->where('sessions.0.state', 'scheduled')
            ->where('sessions.0.details.date', '2026-12-01')
            ->where('sessions.0.details.offering', 'DEMO-CSC101-2026-1')
            ->where('sessions.0.details.announcement', 'none')
            ->where('sessions.0.details.status', 'scheduled')
            ->where('store', '/admin/classroom')
            ->where('offeringLookup', '/admin/classroom/offerings')
            ->where('scope', null)
            ->has('archive.recordings'));
    }

    public function test_the_desk_scopes_to_the_offering_that_linked_to_it(): void
    {
        $this->academicUser();
        $other = Offering::whereExternalOfferingId('DEMO-CSC101-2026-2')->sole();
        ClassSession::forceCreate([
            'offering_id' => $this->offering->id,
            'title' => 'First term seminar',
            'status' => 'scheduled',
            'starts_at' => '2026-12-01 09:00:00',
            'ends_at' => '2026-12-01 10:00:00',
        ]);
        ClassSession::forceCreate([
            'offering_id' => $other->id,
            'title' => 'Second term seminar',
            'status' => 'scheduled',
            'starts_at' => '2027-02-01 09:00:00',
            'ends_at' => '2027-02-01 10:00:00',
        ]);

        $this->get('/admin/classroom?offering='.$this->offering->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Classroom')
            ->has('sessions', 1)
            ->where('sessions.0.title', 'First term seminar')
            ->where('scope.id', 'DEMO-CSC101-2026-1')
            ->where('scope.label', 'DEMO-CSC101 · Introduction to Computing')
            ->where('store', "/admin/classroom?offering={$this->offering->id}"));

        $this->get('/admin/classroom?offering=00000000-0000-7000-8000-000000000000')->assertNotFound();
    }

    public function test_a_scoped_desk_keeps_its_offering_after_scheduling(): void
    {
        $this->academicUser();

        $this->post("/admin/classroom?offering={$this->offering->id}", $this->draft())
            ->assertSessionHasNoErrors()
            ->assertRedirect("/admin/classroom?offering={$this->offering->id}");

        $this->assertSame($this->offering->id, ClassSession::sole()->offering_id);
    }

    public function test_an_administrator_schedules_a_class_against_the_selected_offering(): void
    {
        $this->academicUser();

        $this->post('/admin/classroom', $this->draft())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/classroom');

        $session = ClassSession::sole();
        $this->assertSame($this->offering->id, $session->offering_id);
        $this->assertSame('Scheduled', $session->status->name);
        $this->assertSame('https://conference.example.test/room', $session->meeting_url);
        $this->assertTrue($session->starts_at->equalTo(
            CarbonImmutable::parse('2026-12-01 09:00', config('app.timezone'))->utc(),
        ));
        $this->assertSame(90, (int) $session->starts_at->diffInMinutes($session->ends_at));
    }

    public function test_an_administrator_updates_a_session_of_the_selected_offering(): void
    {
        $this->academicUser();
        $this->schedule('Week 3 seminar');

        $session = ClassSession::sole();
        $this->post(route('admin.classroom.store', $session), [
            ...$this->draft(),
            'title' => 'Week 3 seminar (moved)',
            'start' => '11:00',
            'meetingLink' => '',
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/classroom');

        $session->refresh();
        $this->assertSame('Week 3 seminar (moved)', $session->title);
        $this->assertSame('https://conference.example.test/room', $session->meeting_url);
        $this->assertSame('11:00', $session->starts_at->timezone(config('app.timezone'))->format('H:i'));
        $this->assertDatabaseCount('classes', 1);
    }

    public function test_invalid_sessions_are_rejected(): void
    {
        $this->academicUser();

        $this->post('/admin/classroom', [
            ...$this->draft(),
            'title' => ' ',
            'meetingLink' => 'http://insecure.example.test/room',
        ])->assertSessionHasErrors(['title', 'meetingLink']);

        $this->assertDatabaseCount('classes', 0);
    }

    public function test_the_offering_lookup_requires_two_characters_and_is_not_cached(): void
    {
        $this->academicUser();

        $short = $this->getJson('/admin/classroom/offerings?q=C');
        $short->assertOk()->assertExactJson(['options' => []]);
        $this->assertStringContainsString('no-store', (string) $short->headers->get('Cache-Control'));

        $this->getJson('/admin/classroom/offerings?q=DEM')
            ->assertOk()
            ->assertJsonPath('options.0.value', 'DEMO-CSC101-2026-1');
    }

    public function test_people_without_delivery_authority_cannot_read_or_write(): void
    {
        $this->academicUser('examination_officer');

        $this->get('/admin/classroom')->assertForbidden();
        $this->post('/admin/classroom', $this->draft())->assertForbidden();

        $this->assertDatabaseCount('classes', 0);
    }

    protected function schedule(string $title): void
    {
        $this->post('/admin/classroom', [...$this->draft(), 'title' => $title])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/classroom');
    }

    /** @return array<string, string> */
    protected function draft(): array
    {
        return [
            'offering' => 'DEMO-CSC101-2026-1',
            'title' => 'Week 3 seminar',
            'date' => '2026-12-01',
            'start' => '09:00',
            'duration' => '90 min',
            'meetingLink' => 'https://conference.example.test/room',
        ];
    }
}
