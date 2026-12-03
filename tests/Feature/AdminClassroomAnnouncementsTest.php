<?php

namespace Tests\Feature;

use App\Models\Enrolment;
use App\Models\GuardianAccess;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\NotificationPreferenceChannel;
use App\Models\User;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\ClassroomTestCase;

final class AdminClassroomAnnouncementsTest extends ClassroomTestCase
{
    public function test_omitting_an_announcement_does_not_notify_anyone(): void
    {
        $this->academicUser();

        $this->post('/admin/classroom', $this->draft())
            ->assertSessionHasNoErrors()->assertRedirect('/admin/classroom');

        $this->assertDatabaseCount('classes', 1);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
    }

    public function test_announcing_to_students_excludes_withdrawn_enrolments_and_other_accounts(): void
    {
        $this->academicUser();
        $ada = $this->person('ada');
        Enrolment::where('student_id', $this->person('tunde')->student->id)
            ->where('offering_id', $this->offering->id)->update(['status' => 'withdrawn']);
        User::factory()->create();

        $this->post('/admin/classroom', [...$this->draft(), 'announcement' => 'students'])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/classroom');

        $this->assertSame([$ada->id], Notification::pluck('recipient_id')->all());
        $notice = Notification::sole();
        $this->assertStringContainsString('Week 3 seminar', $notice->body);
        $this->assertStringContainsString('/courses/'.$this->offering->id, $notice->body);
        $this->assertStringNotContainsString('https://conference.example.test/room', $notice->body);
        $this->assertDatabaseHas('notification_deliveries', ['notification_id' => $notice->id]);
    }

    public function test_repeating_the_same_session_payload_and_audience_is_deduplicated(): void
    {
        $this->academicUser();
        $session = $this->classSession();
        $url = route('admin.classroom.store', $session);
        $draft = [...$this->draft(), 'announcement' => 'students'];
        $this->post($url, $draft)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('notifications', 2);
        $noticeIds = Notification::orderBy('id')->pluck('id')->all();
        $deliveries = NotificationDelivery::orderBy('id')->pluck('id')->all();

        $this->post($url, $draft)->assertSessionHasNoErrors()->assertRedirect('/admin/classroom');

        $this->assertSame($noticeIds, Notification::orderBy('id')->pluck('id')->all());
        $this->assertSame($deliveries, NotificationDelivery::orderBy('id')->pluck('id')->all());
        $this->assertDatabaseCount('classes', 1);
    }

    public function test_a_changed_session_time_can_notify_the_same_enrolled_audience_again(): void
    {
        $this->academicUser();
        $session = $this->classSession();
        $url = route('admin.classroom.store', $session);
        $draft = [...$this->draft(), 'announcement' => 'students'];
        $this->post($url, $draft)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('notifications', 2);

        $this->post($url, [...$draft, 'start' => '11:00'])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/classroom');

        $this->assertDatabaseCount('notifications', 4);
        $this->assertSame(2, Notification::where('recipient_id', $this->person('ada')->id)->count());
        $this->assertSame('11:00', $session->fresh()->starts_at->timezone(config('app.timezone'))->format('H:i'));
    }

    public function test_classroom_notices_respect_the_announcement_email_category(): void
    {
        $this->academicUser();
        $ada = $this->person('ada');
        $preference = NotificationPreference::create([
            'user_id' => $ada->id, 'category' => 'announcements', 'cadence' => 'immediate',
        ]);
        NotificationPreferenceChannel::create([
            'notification_preference_id' => $preference->id, 'channel' => 'email', 'enabled' => false,
        ]);

        $this->post('/admin/classroom', [...$this->draft(), 'announcement' => 'students'])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/classroom');

        $notice = Notification::where('recipient_id', $ada->id)->sole();
        $this->assertDatabaseMissing('notification_deliveries', ['notification_id' => $notice->id]);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('notification_deliveries', 1);
    }

    public function test_guardian_announcements_do_not_create_a_session_without_purpose_specific_consent(): void
    {
        $this->academicUser();

        $this->post('/admin/classroom', [...$this->draft(), 'announcement' => 'guardians'])
            ->assertSessionHasErrors('announcement');

        $this->assertDatabaseCount('classes', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    #[TestWith([[]])]
    #[TestWith([['completed_lessons']])]
    public function test_unconfigured_guardian_consent_rejects_the_entire_schedule_update(array $fields): void
    {
        $admin = $this->academicUser();
        $guardian = User::factory()->create();
        $this->artisan('authority:grant', [
            'user' => $guardian->id, 'role' => 'guardian', 'scope' => 'institution',
        ])->assertSuccessful();
        GuardianAccess::forceCreate([
            'guardian_id' => $guardian->id,
            'student_id' => $this->person('ada')->student->id,
            'approved_by' => $admin->id,
            'allowed_fields' => $fields,
        ]);

        $session = $this->classSession();
        $before = $session->fresh()->getRawOriginal();

        $this->post(route('admin.classroom.store', $session), [
            ...$this->draft(), 'title' => 'Must not be saved', 'announcement' => 'guardians',
        ])->assertSessionHasErrors('announcement');

        $this->assertSame($before, $session->fresh()->getRawOriginal());
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
    }
}
