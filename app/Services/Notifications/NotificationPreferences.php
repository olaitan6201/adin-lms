<?php

namespace App\Services\Notifications;

use App\Enums\NotificationCadence;
use App\Enums\NotificationCategory;
use App\Enums\NotificationChannel;
use App\Models\NotificationPreference;
use App\Models\NotificationPreferenceChannel;
use App\Models\NotificationQuietHour;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads and writes the per-account notification preference store. The delivery
 * outbox resolves profiles here, in batches, so a scan does not query per recipient.
 */
final class NotificationPreferences
{
    /**
     * @param  list<string>  $userIds
     * @return array<string, PreferenceProfile>
     */
    public function profilesFor(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        /** @var Collection<string, Collection<int, NotificationPreference>> $preferences */
        $preferences = NotificationPreference::with('channels')
            ->whereIn('user_id', $userIds)
            ->get()
            ->groupBy('user_id');
        $quiet = NotificationQuietHour::whereIn('user_id', $userIds)->get()->keyBy('user_id');
        $profiles = [];
        foreach (array_values(array_unique($userIds)) as $id) {
            $profiles[$id] = $this->profile($preferences->get($id) ?? collect(), $quiet->get($id));
        }

        return $profiles;
    }

    public function profileFor(User $user): PreferenceProfile
    {
        return $this->profilesFor([$user->id])[$user->id];
    }

    /**
     * Stores the whole preference grid for one account in one transaction.
     *
     * @param  array<string, array{cadence?: string, channels?: array<string, bool>}>  $categories
     * @param  array<string, bool>  $switches
     */
    public function save(User $user, array $categories, array $switches): void
    {
        DB::transaction(function () use ($user, $categories, $switches): void {
            foreach (NotificationCategory::cases() as $category) {
                $this->saveCategory($user, $category, $categories[$category->value] ?? []);
            }

            $this->saveQuietHours($user, $switches);
        });
    }

    /**
     * The desk submits every family, cadence and channel, and the Form Request
     * revalidates that whole shape before this runs. A payload that still leaves a
     * family, a cadence or one channel out keeps what the account already chose
     * instead of muting it; only a family the account never saved falls back to the
     * catalogue default.
     *
     * @param  array{cadence?: string, channels?: array<string, bool>}  $input
     */
    private function saveCategory(User $user, NotificationCategory $category, array $input): void
    {
        $preference = NotificationPreference::firstOrNew([
            'user_id' => $user->id,
            'category' => $category->value,
        ]);
        $preference->cadence = $this->cadenceFor($preference, $input);
        $preference->save();

        foreach (NotificationChannel::cases() as $channel) {
            $this->saveChannel($preference, $category, $channel, $input['channels'] ?? []);
        }
    }

    /** @param array{cadence?: string} $input */
    private function cadenceFor(NotificationPreference $preference, array $input): NotificationCadence
    {
        return NotificationCadence::tryFrom((string) ($input['cadence'] ?? ''))
            ?? $preference->cadence
            ?? NotificationPreferenceCatalogue::DEFAULT_CADENCE;
    }

    /** @param array<string, bool> $channels */
    private function saveChannel(
        NotificationPreference $preference,
        NotificationCategory $category,
        NotificationChannel $channel,
        array $channels,
    ): void {
        $row = NotificationPreferenceChannel::firstOrNew([
            'notification_preference_id' => $preference->id,
            'channel' => $channel->value,
        ]);
        $row->enabled = $this->enabledFor($category, $channel, $channels, $row);
        $row->save();
    }

    /**
     * @param  array<string, bool>  $channels
     */
    private function enabledFor(
        NotificationCategory $category,
        NotificationChannel $channel,
        array $channels,
        NotificationPreferenceChannel $row,
    ): bool {
        if (array_key_exists($channel->value, $channels)) {
            return (bool) $channels[$channel->value];
        }

        $defaults = NotificationPreferenceCatalogue::DEFAULT_CHANNELS[$category->value];

        return (bool) ($row->enabled ?? $defaults[$channel->value] ?? false);
    }

    /** @param array<string, bool> $switches */
    private function saveQuietHours(User $user, array $switches): void
    {
        $quiet = NotificationQuietHour::firstOrNew(['user_id' => $user->id]);
        if (! $quiet->exists) {
            $quiet->enabled = true;
            $quiet->quiet_from = NotificationPreferenceCatalogue::QUIET_FROM;
            $quiet->quiet_to = NotificationPreferenceCatalogue::QUIET_TO;
        }

        foreach (NotificationPreferenceCatalogue::SWITCHES as $switch) {
            $key = $switch['key'];
            $stored = $quiet->{$key} ?? NotificationPreferenceCatalogue::DEFAULT_SWITCHES[$key];
            $quiet->{$key} = $switches[$key] ?? $stored;
        }

        $quiet->save();
    }

    private function profile(?Collection $preferences, ?NotificationQuietHour $quiet): PreferenceProfile
    {
        $channels = [];
        $cadences = [];
        foreach ($preferences ?? collect() as $preference) {
            $cadences[$preference->category->value] = $preference->cadence;
            foreach ($preference->channels as $channel) {
                $channels[$preference->category->value][$channel->channel->value] = $channel->enabled;
            }
        }

        return new PreferenceProfile(
            channels: $channels,
            cadences: $cadences,
            switches: $quiet ? $quiet->only(array_column(NotificationPreferenceCatalogue::SWITCHES, 'key')) : [],
            quietHours: (bool) $quiet?->enabled,
            quietFrom: $quiet?->quiet_from ?? NotificationPreferenceCatalogue::QUIET_FROM,
            quietTo: $quiet?->quiet_to ?? NotificationPreferenceCatalogue::QUIET_TO,
            saved: $quiet !== null,
        );
    }
}
