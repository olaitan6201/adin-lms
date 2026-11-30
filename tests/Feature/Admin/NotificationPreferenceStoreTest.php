<?php

namespace Tests\Feature\Admin;

use App\Enums\NotificationCadence;
use App\Enums\NotificationCategory;
use App\Enums\NotificationChannel;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Services\Notifications\NotificationPreferenceCatalogue as Copy;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Database\QueryException;

/**
 * The per-account preference store: what a save writes, what a replayed or partial
 * save keeps, and the defaults an account that never saved stands on.
 */
final class NotificationPreferenceStoreTest extends NotificationPreferenceCase
{
    public function test_saving_writes_every_family_channel_and_switch(): void
    {
        $user = User::factory()->create();
        $this->save($user, ['examinations' => ['cadence' => NotificationCadence::Weekly->value]]);

        $this->assertDatabaseCount('notification_preferences', 6);
        $this->assertDatabaseCount('notification_preference_channels', 18);
        $this->assertDatabaseCount('notification_quiet_hours', 1);
        $preference = NotificationPreference::where('user_id', $user->id)
            ->where('category', NotificationCategory::Examinations->value)
            ->sole();
        $this->assertSame(NotificationCadence::Weekly, $preference->cadence);
        $this->assertInstanceOf(NotificationCategory::class, $preference->category);
        $this->assertTrue(
            $preference->channels->sole(fn ($channel): bool => $channel->channel === NotificationChannel::Push)->enabled,
        );
    }

    public function test_replaying_the_same_save_updates_the_row_instead_of_duplicating_it(): void
    {
        $user = User::factory()->create();
        $this->save($user, ['results' => ['cadence' => NotificationCadence::Weekly->value]]);
        $this->save($user, ['results' => [
            'cadence' => NotificationCadence::Immediate->value,
            'channels' => [NotificationChannel::Email->value => false],
        ]]);

        $this->assertDatabaseCount('notification_preferences', 6);
        $this->assertDatabaseCount('notification_preference_channels', 18);
        $this->assertDatabaseCount('notification_quiet_hours', 1);
        $profile = app(NotificationPreferences::class)->profileFor($user);
        $this->assertSame(NotificationCadence::Immediate, $profile->cadence(NotificationCategory::Results));
        $this->assertFalse($profile->channelEnabled(NotificationCategory::Results, NotificationChannel::Email));
        $this->assertTrue($profile->saved);
    }

    public function test_a_partial_payload_keeps_the_stored_channel_and_the_stored_digest(): void
    {
        $user = User::factory()->create();
        app(NotificationPreferences::class)->save($user, [
            'assignments' => [
                'cadence' => NotificationCadence::Daily->value,
                'channels' => [NotificationChannel::Sms->value => true],
            ],
        ], []);
        app(NotificationPreferences::class)->save($user, [
            'assignments' => ['channels' => [NotificationChannel::Email->value => false]],
        ], []);

        $profile = app(NotificationPreferences::class)->profileFor($user);
        $this->assertSame(NotificationCadence::Daily, $profile->cadence(NotificationCategory::Assignments));
        $this->assertFalse($profile->channelEnabled(NotificationCategory::Assignments, NotificationChannel::Email));
        $this->assertTrue($profile->channelEnabled(NotificationCategory::Assignments, NotificationChannel::Sms));
        $this->assertTrue($profile->channelEnabled(NotificationCategory::Assignments, NotificationChannel::Push));
        $this->assertDatabaseCount('notification_preferences', 6);
        $this->assertDatabaseCount('notification_preference_channels', 18);
    }

    public function test_a_family_absent_from_the_payload_keeps_every_choice_it_already_had(): void
    {
        $user = User::factory()->create();
        app(NotificationPreferences::class)->save($user, [
            'results' => [
                'cadence' => NotificationCadence::Weekly->value,
                'channels' => array_fill_keys(NotificationChannel::values(), false),
            ],
        ], ['weekly_digest' => true]);
        app(NotificationPreferences::class)->save($user, [], []);

        $profile = app(NotificationPreferences::class)->profileFor($user);
        $this->assertSame(NotificationCadence::Weekly, $profile->cadence(NotificationCategory::Results));
        $this->assertFalse($profile->channelEnabled(NotificationCategory::Results, NotificationChannel::Email));
        $this->assertTrue($profile->switchState('weekly_digest'));
        $this->assertSame(Copy::QUIET_FROM, $profile->quietFrom);
    }

    public function test_an_unsaved_account_falls_back_to_the_catalogue_defaults(): void
    {
        $profile = app(NotificationPreferences::class)->profileFor(User::factory()->create());

        $this->assertFalse($profile->saved);
        $this->assertTrue($profile->channelEnabled(NotificationCategory::Approvals, NotificationChannel::Email));
        $this->assertSame(NotificationCadence::Immediate, $profile->cadence(NotificationCategory::Assignments));
        $this->assertSame(Copy::QUIET_FROM, $profile->quietFrom);
        $this->assertSame(Copy::QUIET_TO, $profile->quietTo);
    }

    public function test_one_family_per_account_is_enforced_by_the_database(): void
    {
        $user = User::factory()->create();
        NotificationPreference::forceCreate([
            'user_id' => $user->id,
            'category' => NotificationCategory::Security->value,
            'cadence' => NotificationCadence::Immediate->value,
        ]);
        $this->expectException(QueryException::class);
        NotificationPreference::forceCreate([
            'user_id' => $user->id,
            'category' => NotificationCategory::Security->value,
            'cadence' => NotificationCadence::Daily->value,
        ]);
    }
}
