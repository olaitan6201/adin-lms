<?php

namespace Tests\Feature\Admin;

use App\Enums\NotificationCategory;
use App\Enums\NotificationChannel;
use App\Http\Resources\Notifications\NotificationPreferenceCategoryResource;
use App\Models\User;
use App\Services\Notifications\ChannelTransport;
use App\Services\Notifications\NotificationDeskPage;
use App\Services\Notifications\NotificationPreferences;
use App\Services\Notifications\PreferenceProfile;
use Illuminate\Http\Request;

/**
 * Channel availability on the desk. A channel is only offered as a switch when this
 * portal has a delivery transport registered for it; anything else is reported to
 * the operator as unavailable, whatever the account has stored for it.
 */
final class NotificationTransportDeskTest extends NotificationPreferenceCase
{
    public function test_only_email_has_a_registered_transport(): void
    {
        $this->assertSame(['email', 'push', 'sms'], NotificationChannel::values());
        $this->assertTrue(ChannelTransport::has(NotificationChannel::Email));
        $this->assertFalse(ChannelTransport::has(NotificationChannel::Push));
        $this->assertFalse(ChannelTransport::has(NotificationChannel::Sms));
    }

    public function test_the_desk_marks_every_channel_without_a_transport_unavailable(): void
    {
        $profile = app(NotificationPreferences::class)->profileFor(User::factory()->create());
        $wire = $this->wire($profile);

        $this->assertCount(6, $wire);
        foreach ($wire as $row) {
            $this->assertSame('email', $row['channels'][0]['id']);
            $this->assertTrue($row['channels'][0]['available']);
            $this->assertNull($row['channels'][0]['notice']);
            $this->assertSame('push', $row['channels'][1]['id']);
            $this->assertSame('sms', $row['channels'][2]['id']);
            $this->assertFalse($row['channels'][1]['available']);
            $this->assertFalse($row['channels'][2]['available']);
            $this->assertStringContainsString('no delivery transport', $row['channels'][1]['notice']);
            $this->assertStringContainsString('Push notification has no delivery transport', $row['channels'][1]['notice']);
            $this->assertStringContainsString('SMS has no delivery transport', $row['channels'][2]['notice']);
        }
    }

    public function test_a_stored_push_preference_is_reported_as_saved_but_not_delivering(): void
    {
        $user = User::factory()->create();
        $this->save($user, channels: [
            NotificationChannel::Email->value => false,
            NotificationChannel::Push->value => true,
            NotificationChannel::Sms->value => true,
        ]);
        $wire = $this->wire(app(NotificationPreferences::class)->profileFor($user));
        $assignments = collect($wire)->sole(fn (array $row): bool => $row['id'] === NotificationCategory::Assignments->value);

        $this->assertFalse($assignments['channels'][0]['enabled']);
        $this->assertTrue($assignments['channels'][1]['enabled']);
        $this->assertFalse($assignments['channels'][1]['available']);
        $this->assertTrue($assignments['channels'][2]['enabled']);
        $this->assertFalse($assignments['channels'][2]['available']);
    }

    /**
     * The desk rows as they reach the browser.
     *
     * @return list<array<string, mixed>>
     */
    private function wire(PreferenceProfile $profile): array
    {
        $rows = app(NotificationDeskPage::class)->categories($profile);

        return array_map(
            fn (array $row): array => (new NotificationPreferenceCategoryResource($row))->toArray(Request::create('/', 'GET')),
            $rows,
        );
    }
}
