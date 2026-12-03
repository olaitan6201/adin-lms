<?php

namespace Tests\Feature;

use App\Enums\Learning\ClassStatus;
use App\Models\ClassSession;
use Inertia\Testing\AssertableInertia as Page;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\ClassroomTestCase;

final class AdminClassroomLifecycleTest extends ClassroomTestCase
{
    public function test_a_session_cannot_be_silently_moved_to_a_different_offering(): void
    {
        $this->academicUser();
        $session = $this->classSession();
        $before = $session->fresh()->getRawOriginal();

        $this->post(route('admin.classroom.store', $session), [
            ...$this->draft(),
            'offering' => 'DEMO-CSC102-2026-1',
            'title' => 'Wrong offering update',
        ])->assertSessionHasErrors('offering');

        $this->assertSame($before, $session->fresh()->getRawOriginal());
    }

    #[TestWith(['held'])]
    #[TestWith(['cancelled'])]
    public function test_an_administrator_persists_the_selected_lifecycle_status(string $status): void
    {
        $this->academicUser();
        $session = $this->classSession();

        $this->post(route('admin.classroom.store', $session), [
            ...$this->draft(), 'status' => $status,
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/classroom');

        $this->assertDatabaseHas('classes', ['id' => $session->id, 'status' => $status]);
        $this->get('/admin/classroom')->assertInertia(fn (Page $page) => $page
            ->where('sessions.0.details.status', $status));
    }

    #[TestWith(['status', 'broadcasting'])]
    #[TestWith(['announcement', 'everyone'])]
    public function test_unknown_lifecycle_or_audience_values_do_not_create_a_session(string $field, string $value): void
    {
        $this->academicUser();

        $this->post('/admin/classroom', [...$this->draft(), $field => $value])
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('classes', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_omitted_optional_fields_preserve_the_existing_recording_status_and_meeting_link(): void
    {
        $this->academicUser();
        $material = $this->material();
        $session = $this->materialClass($material);
        $draft = $this->draft();
        unset($draft['meetingLink']);

        $this->post(route('admin.classroom.store', $session), $draft)
            ->assertSessionHasNoErrors()->assertRedirect('/admin/classroom');

        $this->assertDatabaseHas('classes', [
            'id' => $session->id,
            'status' => ClassStatus::Held->value,
            'recording_material_id' => $material->id,
            'meeting_url' => 'https://conference.example.test/room',
        ]);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_omitting_the_audience_preserves_its_selection_without_announcing_again(): void
    {
        $this->academicUser();
        $session = $this->classSession();
        $url = route('admin.classroom.store', $session);
        $this->post($url, [...$this->draft(), 'announcement' => 'students'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('notifications', 2);

        $this->post($url, [...$this->draft(), 'start' => '12:00'])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('notifications', 2);
        $this->get('/admin/classroom')->assertInertia(fn (Page $page) => $page
            ->where('sessions.0.details.announcement', 'students'));
    }

    public function test_clearing_a_meeting_link_requires_the_explicit_clear_flag(): void
    {
        $this->academicUser();
        $session = $this->classSession();

        $this->post(route('admin.classroom.store', $session), [
            ...$this->draft(), 'meetingLink' => '', 'clearMeetingLink' => true,
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/classroom');

        $this->assertNull($session->fresh()->meeting_url);
    }

    public function test_guests_cannot_read_or_schedule_classes(): void
    {
        $this->get('/admin/classroom')->assertRedirect(route('login'));
        $this->post('/admin/classroom', $this->draft())->assertRedirect(route('login'));

        $this->assertDatabaseCount('classes', 0);
    }

    public function test_cancelled_sessions_are_not_presented_as_the_live_room(): void
    {
        $this->academicUser();
        $session = $this->classSession(ClassStatus::Cancelled);
        $session->forceFill(['starts_at' => now()->subMinutes(10), 'ends_at' => now()->addMinutes(50)])->save();

        $this->get('/admin/classroom')->assertOk()->assertInertia(fn (Page $page) => $page
            ->where('room', null)
            ->where('sessions.0.state', 'cancelled'));

        $this->assertSame(ClassStatus::Cancelled, ClassSession::sole()->status);
    }
}
