<?php

namespace Tests\Feature\Community;

use App\Enums\NotificationCadence;
use App\Enums\NotificationCategory;
use App\Models\Announcement;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\Community\NoticeOutbox;
use App\Services\Community\ScanAcademicNotices;
use App\Services\Notifications\NotificationPreferenceCatalogue;
use App\Services\Notifications\NotificationPreferences;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Shared fixtures for the preference-aware delivery tests: one Monday to run the
 * pipeline on, a saved preference grid, and the notice and delivery lookups.
 */
abstract class PreferenceNoticeCase extends CommunityTestCase
{
    protected const MONDAY = '2026-11-30 14:00:00';

    /** Scans a live announcement through the real pipeline and returns its event key. */
    protected function announcement(?string $offeringId): string
    {
        $this->travelTo($this->moment(self::MONDAY));
        $announcement = Announcement::forceCreate([
            'author_id' => $this->person('lecturer')->id,
            'offering_id' => $offeringId,
            'published_at' => $this->moment(self::MONDAY),
            'body' => 'Bring notes',
        ]);
        app(ScanAcademicNotices::class)->announcements($announcement->id);

        return ($offeringId === null ? 'admin:' : 'announcement:').$announcement->id;
    }

    protected function record(User $recipient, string $eventKey): void
    {
        $this->travelTo($this->moment(self::MONDAY));
        app(NoticeOutbox::class)->record(User::whereKey($recipient->id), $eventKey, 'A notice for you.');
    }

    protected function notice(User $recipient, string $eventKey): ?Notification
    {
        return Notification::where('recipient_id', $recipient->id)->where('event_key', $eventKey)->first();
    }

    /** @return Collection<int, NotificationDelivery> */
    protected function deliveries(User $recipient, string $eventKey): Collection
    {
        return NotificationDelivery::where('notification_id', $this->notice($recipient, $eventKey)?->id)->get();
    }

    protected function delivery(User $recipient, string $eventKey): NotificationDelivery
    {
        return $this->deliveries($recipient, $eventKey)->sole();
    }

    protected function moment(string $at): CarbonImmutable
    {
        return CarbonImmutable::parse($at);
    }

    protected function stamp(string $at): int
    {
        return $this->moment($at)->timestamp;
    }

    /**
     * @param  array<string, array{cadence?: string, channels?: array<string, bool>}>  $categories
     * @param  array<string, bool>  $switches
     */
    protected function savePreferences(User $user, array $categories = [], array $switches = []): void
    {
        $payload = [];
        foreach (NotificationCategory::cases() as $case) {
            $channels = NotificationPreferenceCatalogue::DEFAULT_CHANNELS[$case->value];
            foreach ($categories[$case->value]['channels'] ?? [] as $channel => $enabled) {
                $channels[$channel] = $enabled;
            }

            $payload[$case->value] = [
                'cadence' => $categories[$case->value]['cadence'] ?? NotificationCadence::Immediate->value,
                'channels' => $channels,
            ];
        }

        app(NotificationPreferences::class)->save($user, $payload, array_merge(
            NotificationPreferenceCatalogue::DEFAULT_SWITCHES,
            $switches,
        ));
    }
}
