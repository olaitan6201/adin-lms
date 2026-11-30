<?php

namespace App\Services\Notifications;

use App\Enums\NotificationCadence;
use App\Enums\NotificationCategory;
use App\Enums\NotificationChannel;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * One account's effective notification settings, resolved from saved rows or
 * from the catalogue defaults. Decides whether a notice is sent, muted or held.
 */
final class PreferenceProfile
{
    /**
     * @param  array<string, array<string, bool>>  $channels  category value => channel value => enabled
     * @param  array<string, NotificationCadence>  $cadences  category value => cadence
     * @param  array<string, bool>  $switches  quiet-hours switch key => enabled
     */
    public function __construct(
        private readonly array $channels,
        private readonly array $cadences,
        private readonly array $switches,
        public readonly bool $quietHours,
        public readonly string $quietFrom,
        public readonly string $quietTo,
        public readonly bool $saved = false,
    ) {}

    public function channelEnabled(NotificationCategory $category, NotificationChannel $channel): bool
    {
        return $this->channels[$category->value][$channel->value]
            ?? NotificationPreferenceCatalogue::DEFAULT_CHANNELS[$category->value][$channel->value]
            ?? false;
    }

    public function cadence(NotificationCategory $category): NotificationCadence
    {
        return $this->cadences[$category->value] ?? NotificationPreferenceCatalogue::DEFAULT_CADENCE;
    }

    public function switchState(string $key): bool
    {
        return $this->switches[$key] ?? NotificationPreferenceCatalogue::DEFAULT_SWITCHES[$key];
    }

    /**
     * True when at least one notice family still uses the email channel, which is
     * what a test delivery exercises.
     */
    public function emailChannelOpen(): bool
    {
        foreach (NotificationCategory::cases() as $category) {
            if ($this->channelEnabled($category, NotificationChannel::Email)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The attempt time for an email delivery, or null when the account mutes it.
     */
    public function emailDeliveryAt(?NotificationCategory $category, string $eventKey, DateTimeInterface $now): ?CarbonImmutable
    {
        if ($category === null) {
            return $this->moment($now);
        }

        if (! $this->channelEnabled($category, NotificationChannel::Email) || ! $this->announcementsAllowed($eventKey)) {
            return null;
        }

        if ($this->cadence($category) === NotificationCadence::Immediate) {
            return $this->moment($now);
        }

        if ($category === NotificationCategory::Security && $this->switchState('security_breaks_through')) {
            return $this->moment($now);
        }

        return $this->digestMoment($category, $this->moment($now));
    }

    private function announcementsAllowed(string $eventKey): bool
    {
        return match (explode(':', $eventKey, 2)[0]) {
            'admin' => $this->switchState('institutional_notices'),
            'announcement' => $this->switchState('course_notices'),
            default => true,
        };
    }

    private function digestMoment(NotificationCategory $category, CarbonImmutable $now): CarbonImmutable
    {
        if (! $this->quietHours) {
            return $this->cadence($category) === NotificationCadence::Weekly ? $now->addWeek() : $now->addDay();
        }

        [$hour, $minute] = array_map('intval', explode(':', $this->quietTo));
        $weekly = $this->cadence($category) === NotificationCadence::Weekly && $this->switchState('weekly_digest');
        $day = $weekly ? $now->modify('next friday') : $now;
        $digest = $day->setTime($hour, $minute, 0);

        return $digest->lte($now) ? $digest->addDay() : $digest;
    }

    private function moment(DateTimeInterface $now): CarbonImmutable
    {
        return CarbonImmutable::instance($now);
    }
}
