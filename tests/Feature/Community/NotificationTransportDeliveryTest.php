<?php

namespace Tests\Feature\Community;

use App\Enums\NotificationChannel;
use App\Models\Notification;
use App\Models\NotificationDelivery;

/**
 * What the channels without a registered transport can and cannot do. They are
 * stored preferences the desk shows as unavailable: switching them can neither
 * invent a delivery nor mute one the email transport would have planned.
 */
final class NotificationTransportDeliveryTest extends PreferenceNoticeCase
{
    public function test_enabling_only_push_and_sms_creates_no_delivery(): void
    {
        $recipient = $this->person('ada');
        $this->savePreferences($recipient, [
            'announcements' => ['channels' => [
                NotificationChannel::Email->value => false,
                NotificationChannel::Push->value => true,
                NotificationChannel::Sms->value => true,
            ]],
        ]);
        $this->record($recipient, 'announcement:push-only');

        $this->assertNotNull($this->notice($recipient, 'announcement:push-only'));
        $this->assertSame(0, NotificationDelivery::count());
    }

    public function test_an_enabled_push_or_sms_channel_adds_no_delivery_row_of_its_own(): void
    {
        $recipient = $this->person('ada');
        $this->savePreferences($recipient, [
            'announcements' => ['channels' => [
                NotificationChannel::Email->value => true,
                NotificationChannel::Push->value => true,
                NotificationChannel::Sms->value => true,
            ]],
        ]);
        $this->record($recipient, 'announcement:all-channels');
        $deliveries = $this->deliveries($recipient, 'announcement:all-channels');

        $this->assertCount(1, $deliveries);
        $this->assertSame(NotificationChannel::Email, $deliveries->sole()->channel);
        $this->assertSame(0, NotificationDelivery::where('channel', NotificationChannel::Push->value)->count());
        $this->assertSame(0, NotificationDelivery::where('channel', NotificationChannel::Sms->value)->count());
    }

    public function test_muting_push_and_sms_leaves_the_email_delivery_alone(): void
    {
        $recipient = $this->person('ada');
        $this->savePreferences($recipient, [
            'announcements' => ['channels' => [
                NotificationChannel::Email->value => true,
                NotificationChannel::Push->value => false,
                NotificationChannel::Sms->value => false,
            ]],
        ]);
        $this->record($recipient, 'announcement:email-only');

        $this->assertSame(
            $this->stamp(self::MONDAY),
            $this->delivery($recipient, 'announcement:email-only')->next_attempt_at->timestamp,
        );
        $this->assertSame(1, NotificationDelivery::count());
    }

    public function test_a_push_only_approval_preference_delivers_nothing(): void
    {
        $recipient = $this->person('ada');
        $this->savePreferences($recipient, [
            'approvals' => ['channels' => [
                NotificationChannel::Email->value => false,
                NotificationChannel::Push->value => true,
                NotificationChannel::Sms->value => true,
            ]],
        ]);
        $this->record($recipient, 'approval:waiting');
        $channels = NotificationDelivery::whereIn(
            'notification_id',
            Notification::where('event_key', 'approval:waiting')->pluck('id'),
        )->pluck('channel')->unique()->all();

        $this->assertSame([], $channels);
    }
}
