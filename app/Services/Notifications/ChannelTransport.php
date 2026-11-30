<?php

namespace App\Services\Notifications;

use App\Enums\NotificationChannel;
use App\Jobs\DeliverCommunityEmail;

/**
 * The channels this portal can actually deliver a notice on. Each entry names the
 * queued job that performs the delivery, so the claim can be followed to the code
 * that sends. A channel that is not registered here is a stored preference only:
 * the settings desk renders it as unavailable and the outbox plans no delivery for
 * it. Register a channel in the same change that ships the job that delivers on it.
 */
final class ChannelTransport
{
    /** @var array<string, class-string> channel wire value => the job that delivers on it */
    private const REGISTERED = [
        NotificationChannel::Email->value => DeliverCommunityEmail::class,
    ];

    public static function has(NotificationChannel $channel): bool
    {
        return isset(self::REGISTERED[$channel->value]);
    }
}
