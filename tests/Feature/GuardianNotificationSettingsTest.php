<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Academics\AcademicNavigation;
use Database\Seeders\AuthoritySeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Admin\NotificationPreferenceCase;

final class GuardianNotificationSettingsTest extends NotificationPreferenceCase
{
    public function test_the_guardian_desk_is_behind_login(): void
    {
        $this->get('/guardian/settings/notifications')->assertRedirect(route('login'));
    }

    public function test_a_guardian_saves_their_own_preferences_from_the_guardian_desk(): void
    {
        $guardian = $this->guardian();

        $this->get('/guardian/settings/notifications')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Settings/Notifications')
            ->where('context', 'guardian')
            ->where('actions.save', '/guardian/settings/notifications')
            ->where('actions.test', '/guardian/settings/notifications/test')
            ->where('canSignOutDevices', false));

        $this->put('/guardian/settings/notifications', $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/guardian/settings/notifications');

        $this->assertDatabaseHas('notification_preferences', [
            'user_id' => $guardian->id, 'category' => 'announcements',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $guardian->id, 'action' => 'notifications.preferences.saved',
        ]);
    }

    public function test_guardian_navigation_points_at_the_guardian_desk(): void
    {
        $guardian = $this->guardian();

        $links = app(AcademicNavigation::class)->forUser($guardian->fresh());

        $this->assertContains('/guardian/settings/notifications', array_column($links, 'href'));
    }

    private function guardian(): User
    {
        $this->seed(AuthoritySeeder::class);
        $guardian = User::factory()->create();
        $this->artisan('authority:grant', [
            'user' => $guardian->id, 'role' => 'guardian', 'scope' => 'institution',
        ])->assertSuccessful();
        $this->actingAs($guardian->fresh())->withSession(['security.mfa_user' => $guardian->id]);

        return $guardian;
    }
}
