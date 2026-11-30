<?php

namespace App\Services\Notifications;

use App\Enums\DeliveryStatus;
use App\Jobs\DeliverCommunityEmail;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\Community\NoticeOutbox;
use Illuminate\Support\Str;

/**
 * Sends a clearly labelled test notice for one account through the real outbox,
 * so the reported outcome is what the delivery pipeline actually did.
 */
final class TestNotice
{
    private const BODY = 'Test notification from Adin LMS: this confirms the email channel on your account.';

    public function __construct(
        private NoticeOutbox $outbox,
        private NotificationPreferences $preferences,
    ) {}

    /**
     * @return array{status: string, address: string}
     */
    public function send(User $user): array
    {
        if (! $this->preferences->profileFor($user)->emailChannelOpen()) {
            return ['status' => 'muted', 'address' => $user->email];
        }

        $key = 'test:'.((string) Str::uuid7());
        $this->outbox->record(User::whereKey($user->id), $key, self::BODY);
        $notice = Notification::where('recipient_id', $user->id)->where('event_key', $key)->first();
        $delivery = $notice === null
            ? null
            : NotificationDelivery::where('notification_id', $notice->id)->first();
        if ($delivery === null) {
            return ['status' => 'muted', 'address' => $user->email];
        }

        DeliverCommunityEmail::dispatch($delivery->id);
        $delivery->refresh();

        return [
            'status' => $delivery->status === DeliveryStatus::Delivered ? 'sent' : 'queued',
            'address' => $user->email,
        ];
    }
}
