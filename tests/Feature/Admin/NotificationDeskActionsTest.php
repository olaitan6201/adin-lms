<?php

namespace Tests\Feature\Admin;

use App\Enums\AuthenticationOutcome;
use App\Enums\DeviceSessionState;
use App\Enums\NotificationChannel;
use App\Http\Controllers\Admin\Settings\NotificationSettingsController;
use App\Models\AuditLog;
use App\Models\LoginEvent;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;
use App\Services\Notifications\SignedInDevices;
use App\Services\Notifications\TestNotice;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The desk actions that touch a live account: the device list read from the session
 * surface the security desk owns, the revocation it records, and the test notice
 * that goes through the real delivery pipeline.
 */
final class NotificationDeskActionsTest extends NotificationPreferenceCase
{
    public function test_devices_come_from_the_existing_session_surface(): void
    {
        $actor = User::factory()->create();
        $current = $this->authSession($actor, 'current-token');
        $other = $this->authSession($actor, 'other-token');
        $this->authSession($actor, 'stale-token', ['expires_at' => now()->subMinute()]);
        $request = $this->requestAs($actor, 'current-token', 'Mozilla/5.0 (Windows NT 10.0) Chrome/120');

        $rows = app(SignedInDevices::class)->list($actor, $request);

        $this->assertCount(2, $rows);
        $this->assertSame(DeviceSessionState::CurrentSession, $rows[0]['state']);
        $this->assertSame('Chrome on Windows', $rows[0]['device']);
        $this->assertSame('Not recorded for this session', $rows[1]['device']);
        $this->assertSame(1, app(SignedInDevices::class)->signOutOthers($actor, $request));
        $this->assertNull($current->fresh()->revoked_at);
        $this->assertNotNull($other->fresh()->revoked_at);
    }

    public function test_revoking_other_devices_attributes_the_signed_in_actor(): void
    {
        $actor = User::factory()->create();
        $revoked = $this->authSession($actor, 'other-token');
        $request = $this->requestAs($actor, 'current-token');

        $this->assertSame(1, app(SignedInDevices::class)->signOutOthers($actor, $request));

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $actor->id,
            'subject_key' => "auth_sessions:$revoked->id",
            'action' => AuthenticationOutcome::SessionRevoked->value,
        ]);
        $this->assertSame(1, AuditLog::where('action', AuthenticationOutcome::SessionRevoked->value)->count());
        $this->assertSame(1, LoginEvent::where('user_id', $actor->id)->where('outcome', AuthenticationOutcome::SessionRevoked->value)->count());
    }

    public function test_revocation_never_touches_an_account_the_actor_is_not(): void
    {
        $actor = User::factory()->create();
        $stranger = User::factory()->create();
        $own = $this->authSession($actor, 'actor-other');
        $foreign = $this->authSession($stranger, 'stranger-current');
        $request = $this->requestAs($actor, 'actor-current');
        $request->setUserResolver(fn () => $stranger);

        app(SignedInDevices::class)->signOutOthers($actor, $request);

        $this->assertNotNull($own->fresh()->revoked_at);
        $this->assertNull($foreign->fresh()->revoked_at);
        $this->assertSame([$actor->id], AuditLog::pluck('actor_id')->unique()->all());
    }

    public function test_device_sign_out_is_refused_before_any_session_is_revoked(): void
    {
        $actor = User::factory()->create();
        $other = $this->authSession($actor, 'other-token');
        $request = $this->requestAs($actor, 'current-token');

        try {
            app(NotificationSettingsController::class)->destroyDevices(
                $request,
                app(ScopedAuthority::class),
                app(SignedInDevices::class),
            );
            $this->fail('The desk revoked devices for an account that may not manage sessions.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertNull($other->fresh()->revoked_at);
        $this->assertDatabaseEmpty('audit_logs');
        $this->assertDatabaseEmpty('login_events');
    }

    public function test_a_test_notice_uses_the_real_pipeline_and_reports_the_outcome(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'store@example.test']);

        $result = app(TestNotice::class)->send($user);

        $this->assertSame('sent', $result['status']);
        $this->assertSame('store@example.test', $result['address']);
        $notice = Notification::where('recipient_id', $user->id)->sole();
        $this->assertTrue(str_starts_with($notice->event_key, 'test:'));
        $this->assertStringContainsString('Test notification', $notice->body);
        $this->assertSame('delivered', NotificationDelivery::sole()->status->value);
    }

    public function test_a_fully_muted_account_is_told_no_test_delivery_was_created(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $this->save($user, channels: array_fill_keys(NotificationChannel::values(), false));

        $this->assertSame('muted', app(TestNotice::class)->send($user)['status']);
        $this->assertDatabaseCount('notifications', 0);
        Mail::assertNothingSent();
    }
}
