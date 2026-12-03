<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\ClassroomTestCase;

final class AdminClassroomMeetingTest extends ClassroomTestCase
{
    public function test_a_jitsi_room_is_issued_once_and_survives_edits(): void
    {
        $this->academicUser();
        $this->post('/admin/classroom', [...$this->draft(), 'meetingProvider' => 'jitsi'])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/classroom');

        $session = ClassSession::sole();
        $this->assertSame('jitsi', $session->meeting_provider?->value);
        $this->assertSame('https://meet.jit.si/'.$session->meeting_room, $session->meeting_url);

        $this->post(route('admin.classroom.store', $session), [
            ...$this->draft(),
            'meetingProvider' => 'jitsi',
            'title' => 'Renamed seminar',
        ])->assertSessionHasNoErrors();

        $this->assertSame($session->meeting_room, $session->fresh()->meeting_room);
        $this->assertSame($session->meeting_url, $session->fresh()->meeting_url);
    }

    public function test_a_daily_room_is_minted_for_the_class_window(): void
    {
        $this->dailyConfigured();
        Http::fake(['api.daily.test/*' => Http::response(['url' => 'https://demo.daily.co/adin-room', 'name' => 'adin-room'])]);
        $this->academicUser();

        $this->post('/admin/classroom', [...$this->draft(), 'meetingProvider' => 'daily'])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/classroom');

        $starts = CarbonImmutable::parse('2026-12-01 09:00', config('app.timezone'));
        Http::assertSent(fn (Request $request): bool => $request['privacy'] === 'public'
            && $request['properties']['nbf'] === $starts->subMinutes(15)->getTimestamp()
            && $request['properties']['exp'] === $starts->addMinutes(90)->addHour()->getTimestamp());

        $session = ClassSession::sole();
        $this->assertSame('daily', $session->meeting_provider?->value);
        $this->assertSame('https://demo.daily.co/adin-room', $session->meeting_url);
    }

    public function test_daily_fails_closed_when_the_institution_is_not_configured(): void
    {
        config([
            'learning.conferencing.daily.domain' => null,
            'learning.conferencing.daily.api_key' => null,
        ]);
        Http::fake();
        $this->academicUser();

        $this->post('/admin/classroom', [...$this->draft(), 'meetingProvider' => 'daily'])
            ->assertSessionHasErrors('meetingProvider');

        $this->assertDatabaseCount('classes', 0);
        Http::assertNothingSent();
    }

    public function test_a_daily_failure_does_not_persist_a_session(): void
    {
        $this->dailyConfigured();
        Http::fake(['api.daily.test/*' => Http::response(['error' => 'unavailable'], 500)]);
        $this->academicUser();

        $this->post('/admin/classroom', [...$this->draft(), 'meetingProvider' => 'daily'])
            ->assertSessionHasErrors('meetingProvider');

        $this->assertDatabaseCount('classes', 0);
    }

    public function test_meet_and_zoom_links_must_match_the_provider_host(): void
    {
        $this->academicUser();
        $this->post('/admin/classroom', [
            ...$this->draft(),
            'meetingProvider' => 'meet',
            'meetingLink' => 'https://example.org/room',
        ])->assertSessionHasErrors('meetingLink');
        $this->assertDatabaseCount('classes', 0);

        $this->post('/admin/classroom', [
            ...$this->draft(),
            'meetingProvider' => 'zoom',
            'meetingLink' => 'https://us02web.zoom.us/j/912345',
        ])->assertSessionHasNoErrors();

        $session = ClassSession::sole();
        $this->assertSame('zoom', $session->meeting_provider?->value);
        $this->assertNull($session->meeting_room);
    }

    public function test_clearing_a_meeting_removes_the_provider_and_room(): void
    {
        $this->academicUser();
        $this->post('/admin/classroom', [...$this->draft(), 'meetingProvider' => 'jitsi'])->assertSessionHasNoErrors();
        $session = ClassSession::sole();

        $this->post(route('admin.classroom.store', $session), [
            ...$this->draft(),
            'meetingProvider' => null,
            'meetingLink' => '',
            'clearMeetingLink' => true,
        ])->assertSessionHasNoErrors();

        $cleared = $session->fresh();
        $this->assertNull($cleared->meeting_provider);
        $this->assertNull($cleared->meeting_room);
        $this->assertNull($cleared->meeting_url);
    }

    public function test_the_live_room_embeds_jitsi_and_links_other_providers(): void
    {
        $this->academicUser();
        $this->post('/admin/classroom', [...$this->draft(), 'meetingProvider' => 'jitsi'])->assertSessionHasNoErrors();
        ClassSession::sole()->forceFill(['starts_at' => now()->subMinutes(10), 'ends_at' => now()->addMinutes(50)])->save();

        $this->get('/admin/classroom')->assertInertia(fn (Page $page) => $page
            ->where('room.meeting.provider', 'jitsi')
            ->where('room.meeting.embeddable', true)
            ->where('room.meeting.embedUrl', 'https://meet.jit.si/'.ClassSession::sole()->meeting_room));
    }

    public function test_users_without_a_scheduling_capability_cannot_choose_a_provider(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/admin/classroom', [...$this->draft(), 'meetingProvider' => 'jitsi'])
            ->assertForbidden();

        $this->assertDatabaseCount('classes', 0);
    }

    private function dailyConfigured(): void
    {
        config([
            'learning.conferencing.daily.domain' => 'demo.daily.co',
            'learning.conferencing.daily.api_key' => 'test-key',
            'learning.conferencing.daily.api_base' => 'https://api.daily.test/v1',
        ]);
    }
}
