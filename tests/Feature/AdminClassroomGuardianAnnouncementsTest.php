<?php

namespace Tests\Feature;

use App\Models\Enrolment;
use App\Models\GuardianAccess;
use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\NotificationPreferenceChannel;
use App\Models\User;
use Tests\Support\ClassroomTestCase;

final class AdminClassroomGuardianAnnouncementsTest extends ClassroomTestCase
{
    public function test_a_guardian_who_enabled_announcements_receives_the_class_notice(): void
    {
        $admin = $this->academicUser();
        $guardian = $this->guardian($admin);
        $this->guardian($admin, consented: false);

        $this->post('/admin/classroom', [...$this->draft(), 'announcement' => 'guardians'])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/classroom');

        $this->assertSame([$guardian->id], Notification::pluck('recipient_id')->all());
        $notice = Notification::sole();
        $this->assertStringContainsString('Week 3 seminar', $notice->body);
        $this->assertStringContainsString('/guardian', $notice->body);
        $this->assertStringNotContainsString('/courses/', $notice->body);
        $this->assertDatabaseHas('notification_deliveries', ['notification_id' => $notice->id]);
    }

    public function test_a_withdrawn_enrolment_removes_its_guardian_from_the_audience(): void
    {
        $admin = $this->academicUser();
        $this->guardian($admin);
        Enrolment::where('student_id', $this->person('ada')->student->id)
            ->where('offering_id', $this->offering->id)->update(['status' => 'withdrawn']);

        $this->post('/admin/classroom', [...$this->draft(), 'announcement' => 'guardians'])
            ->assertSessionHasErrors('announcement');

        $this->assertDatabaseCount('classes', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_a_revoked_access_record_does_not_count_as_consent(): void
    {
        $admin = $this->academicUser();
        $guardian = $this->guardian($admin);
        GuardianAccess::where('guardian_id', $guardian->id)->update(['revoked_at' => now()]);

        $this->post('/admin/classroom', [...$this->draft(), 'announcement' => 'guardians'])
            ->assertSessionHasErrors('announcement');

        $this->assertDatabaseCount('classes', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    private function guardian(User $approvedBy, bool $consented = true): User
    {
        $guardian = User::factory()->create();
        $this->artisan('authority:grant', [
            'user' => $guardian->id, 'role' => 'guardian', 'scope' => 'institution',
        ])->assertSuccessful();
        GuardianAccess::forceCreate([
            'guardian_id' => $guardian->id,
            'student_id' => $this->person('ada')->student->id,
            'approved_by' => $approvedBy->id,
            'allowed_fields' => ['completed_lessons'],
        ]);

        if ($consented) {
            $preference = NotificationPreference::create([
                'user_id' => $guardian->id, 'category' => 'announcements', 'cadence' => 'immediate',
            ]);
            NotificationPreferenceChannel::create([
                'notification_preference_id' => $preference->id, 'channel' => 'email', 'enabled' => true,
            ]);
        }

        return $guardian;
    }
}
