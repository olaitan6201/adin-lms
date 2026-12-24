<?php

namespace App\Services\Community;

use App\Enums\DeliveryStatus;
use App\Enums\NotificationCategory;
use App\Enums\NotificationChannel;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Services\Notifications\ChannelTransport;
use App\Services\Notifications\NotificationPreferences;
use App\Services\Notifications\PreferenceProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class NoticeOutbox
{
    public function __construct(private NotificationPreferences $preferences) {}

    public function record(Builder $audience, string $key, string $body): void
    {
        $category = NotificationCategory::forEventKey($key);
        $audience->select('id')->chunkById(200, function (Collection $recipients) use ($key, $body, $category): void {
            $profiles = $this->preferences->profilesFor($recipients->pluck('id')->map(fn ($id): string => (string) $id)->all());
            foreach ($recipients as $recipient) {
                $this->capture((string) $recipient->id, $key, $body, $category, $profiles[(string) $recipient->id]);
            }
        });
    }

    /**
     * Records the durable notice first, then plans the email delivery the recipient's
     * saved preferences allow. A muted category or channel creates no delivery; a
     * digest cadence defers the attempt instead. Only a channel with a registered
     * transport is ever planned, so a saved push or SMS preference cannot fabricate a
     * delivery row for a portal that has no way to send one.
     */
    private function capture(
        string $recipientId,
        string $key,
        string $body,
        ?NotificationCategory $category,
        PreferenceProfile $profile,
    ): void {
        $identity = ['recipient_id' => $recipientId, 'event_key' => $key];
        if (Notification::where($identity)->exists()) {
            return;
        }

        DB::transaction(function () use ($identity, $key, $body, $category, $profile): void {
            $id = (string) Str::uuid7();
            Notification::upsert(
                [$identity + ['id' => $id, 'body' => $body, 'created_at' => now()]],
                ['recipient_id', 'event_key'],
                ['event_key'],
            );
            if (
                Notification::whereKey($id)
                    ->lockForUpdate()
                    ->first(['id']) === null
            ) {
                return;
            }

            $attempt = $profile->emailDeliveryAt($category, $key, now());
            if ($attempt === null) {
                return;
            }

            if (! ChannelTransport::has(NotificationChannel::Email)) {
                return;
            }

            NotificationDelivery::forceCreate([
                'notification_id' => $id,
                'channel' => NotificationChannel::Email,
                'status' => DeliveryStatus::Pending,
                'next_attempt_at' => $attempt,
            ]);
        }, 3);
    }
}
