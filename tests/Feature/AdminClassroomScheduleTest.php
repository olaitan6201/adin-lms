<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\Offering;
use Carbon\CarbonImmutable;
use Tests\Support\ClassroomTestCase;

final class AdminClassroomScheduleTest extends ClassroomTestCase
{
    public function test_a_class_scheduled_from_the_scoped_desk_stays_in_that_offering(): void
    {
        $this->academicUser();

        $this->post($this->deskUrl(), $this->draft())
            ->assertSessionHasNoErrors()
            ->assertRedirect($this->deskUrl());

        $session = ClassSession::sole();
        $this->assertSame($this->offering->id, $session->offering_id);
        $this->assertSame('Scheduled', $session->status->name);
        $this->assertSame('https://conference.example.test/room', $session->meeting_url);
        $this->assertTrue($session->starts_at->equalTo(
            CarbonImmutable::parse('2026-12-01 09:00', config('app.timezone'))->utc(),
        ));
        $this->assertSame(90, (int) $session->starts_at->diffInMinutes($session->ends_at));
    }

    public function test_a_body_offering_that_disagrees_with_the_path_is_rejected_without_saving(): void
    {
        $this->academicUser();

        $this->post($this->deskUrl(), [...$this->draft(), 'offering' => 'DEMO-CSC102-2026-1'])
            ->assertSessionHasErrors('offering');

        $this->assertDatabaseCount('classes', 0);
    }

    public function test_a_session_that_belongs_to_another_offering_cannot_be_reached_through_this_path(): void
    {
        $this->academicUser();
        $session = $this->classSession();
        $other = Offering::whereExternalOfferingId('DEMO-CSC102-2026-1')->sole();

        $this->post($this->deskUrl($other)."/{$session->id}", [
            ...$this->draft(),
            'offering' => $other->external_offering_id,
            'title' => 'Wrong offering update',
        ])->assertSessionHasErrors('offering');

        $this->assertSame('Week 3 seminar', $session->fresh()->title);
    }

    public function test_an_administrator_updates_a_session_of_the_offering_in_the_path(): void
    {
        $this->academicUser();
        $session = $this->classSession();

        $this->post($this->storeUrl($session), [
            ...$this->draft(),
            'title' => 'Week 3 seminar (moved)',
            'start' => '11:00',
            'meetingLink' => '',
        ])->assertSessionHasNoErrors()->assertRedirect($this->deskUrl());

        $session->refresh();
        $this->assertSame('Week 3 seminar (moved)', $session->title);
        $this->assertSame('https://conference.example.test/room', $session->meeting_url);
        $this->assertSame('11:00', $session->starts_at->timezone(config('app.timezone'))->format('H:i'));
        $this->assertDatabaseCount('classes', 1);
    }

    public function test_invalid_sessions_are_rejected(): void
    {
        $this->academicUser();

        $this->post($this->deskUrl(), [
            ...$this->draft(),
            'title' => ' ',
            'meetingLink' => 'http://insecure.example.test/room',
        ])->assertSessionHasErrors(['title', 'meetingLink']);

        $this->assertDatabaseCount('classes', 0);
    }

    public function test_people_without_delivery_authority_cannot_write(): void
    {
        $this->academicUser('examination_officer');

        $this->post($this->deskUrl(), $this->draft())->assertForbidden();

        $this->assertDatabaseCount('classes', 0);
    }
}
