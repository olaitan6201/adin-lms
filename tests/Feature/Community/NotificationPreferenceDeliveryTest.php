<?php

namespace Tests\Feature\Community;

use App\Enums\NotificationCadence;
use App\Enums\NotificationChannel;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\Community\NoticeOutbox;

/**
 * The saved preference grid as the delivery pipeline reads it: what is muted, what
 * is held to a digest window, and what is never gated.
 */
class NotificationPreferenceDeliveryTest extends PreferenceNoticeCase
{
    public function test_a_muted_email_channel_keeps_the_notice_but_stops_the_delivery(): void
    {
        $recipient = $this->person('ada');
        $this->savePreferences($recipient, [
            'announcements' => ['channels' => [NotificationChannel::Email->value => false]],
        ]);
        $event = $this->announcement($this->course()->id);

        $this->assertNotNull($this->notice($recipient, $event));
        $this->assertSame(0, $this->deliveries($recipient, $event)->count());
    }

    public function test_an_account_that_never_saved_preferences_is_still_notified(): void
    {
        $recipient = $this->person('ada');
        $event = $this->announcement($this->course()->id);

        $this->assertSame(
            $this->stamp(self::MONDAY),
            $this->delivery($recipient, $event)->next_attempt_at->timestamp,
        );
    }

    public function test_the_announcement_scope_decides_which_announcements_reach_the_mailbox(): void
    {
        $recipient = $this->person('ada');
        $this->savePreferences($recipient, switches: ['institutional_notices' => false]);
        $institution = $this->announcement(null);
        $course = $this->announcement($this->course()->id);

        $this->assertSame(0, $this->deliveries($recipient, $institution)->count());
        $this->assertSame(1, $this->deliveries($recipient, $course)->count());
    }

    public function test_a_digest_cadence_defers_the_attempt_and_the_later_run_sends_it(): void
    {
        $recipient = $this->person('ada');
        $this->savePreferences($recipient, ['announcements' => ['cadence' => NotificationCadence::Daily->value]]);
        $event = $this->announcement($this->course()->id);

        $this->artisan('community:notify')->assertSuccessful();
        $delivery = $this->delivery($recipient, $event);
        $this->assertSame('pending', $delivery->status->value);
        $this->assertSame($this->stamp('2026-12-01 07:00:00'), $delivery->next_attempt_at->timestamp);
        $this->travelTo($delivery->next_attempt_at->addMinute());
        $this->artisan('community:notify')->assertSuccessful();
        $this->assertSame('delivered', $delivery->fresh()->status->value);
    }

    public function test_the_weekly_digest_switch_moves_the_release_to_friday(): void
    {
        $recipient = $this->person('ada');
        $this->savePreferences(
            $recipient,
            ['announcements' => ['cadence' => NotificationCadence::Weekly->value]],
            ['weekly_digest' => true],
        );
        $event = $this->announcement($this->course()->id);

        $this->assertSame(
            $this->stamp('2026-12-04 07:00:00'),
            $this->delivery($recipient, $event)->next_attempt_at->timestamp,
        );
    }

    public function test_a_weekly_family_without_the_digest_releases_on_the_next_daily_window(): void
    {
        $recipient = $this->person('ada');
        $this->savePreferences($recipient, ['announcements' => ['cadence' => NotificationCadence::Weekly->value]]);
        $event = $this->announcement($this->course()->id);

        $this->assertSame(
            $this->stamp('2026-12-01 07:00:00'),
            $this->delivery($recipient, $event)->next_attempt_at->timestamp,
        );
    }

    public function test_security_notices_break_through_quiet_hours_only_while_the_switch_is_on(): void
    {
        $recipient = $this->person('ada');
        $this->savePreferences($recipient, ['security' => ['cadence' => NotificationCadence::Daily->value]]);
        $this->record($recipient, 'security:new-device');
        $this->assertSame(
            $this->stamp(self::MONDAY),
            $this->delivery($recipient, 'security:new-device')->next_attempt_at->timestamp,
        );

        $this->savePreferences(
            $recipient,
            ['security' => ['cadence' => NotificationCadence::Daily->value]],
            ['security_breaks_through' => false],
        );
        $this->record($recipient, 'security:second-factor');
        $this->assertSame(
            $this->stamp('2026-12-01 07:00:00'),
            $this->delivery($recipient, 'security:second-factor')->next_attempt_at->timestamp,
        );
    }

    public function test_notice_families_outside_the_preference_grid_are_never_gated(): void
    {
        $recipient = $this->person('ada');
        $this->savePreferences($recipient, [
            'assignments' => ['channels' => array_fill_keys(NotificationChannel::values(), false)],
        ]);
        $this->record($recipient, 'material:unmapped-version');
        $this->record($recipient, 'assignment:muted-work');

        $this->assertSame(
            $this->stamp(self::MONDAY),
            $this->delivery($recipient, 'material:unmapped-version')->next_attempt_at->timestamp,
        );
        $this->assertSame(0, $this->deliveries($recipient, 'assignment:muted-work')->count());
    }

    public function test_replaying_the_same_event_records_one_notice_and_one_delivery(): void
    {
        $recipient = $this->person('ada');
        $this->record($recipient, 'announcement:replayed');
        $this->record($recipient, 'announcement:replayed');

        $this->assertSame(1, Notification::where('event_key', 'announcement:replayed')->count());
        $this->assertSame(1, $this->deliveries($recipient, 'announcement:replayed')->count());
    }

    public function test_an_audience_larger_than_one_batch_loses_no_recipient(): void
    {
        User::factory()->count(210)->create();
        $this->travelTo($this->moment(self::MONDAY));

        app(NoticeOutbox::class)->record(User::query(), 'admin:whole-institution', 'Campus news.');
        $notices = Notification::where('event_key', 'admin:whole-institution')->count();

        $this->assertSame(User::count(), $notices);
        $this->assertSame($notices, NotificationDelivery::where('channel', NotificationChannel::Email->value)->count());
    }
}
