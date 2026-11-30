<?php

namespace Tests\Feature\Admin;

use App\Enums\NotificationCategory;
use App\Http\Requests\Admin\Settings\UpdateNotificationPreferencesRequest;
use App\Models\NotificationPreference;
use App\Models\NotificationQuietHour;
use App\Models\User;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;

/**
 * The submit boundary of the settings desk: every family, cadence, channel and
 * switch is revalidated on the server, an actor who is not signed in is refused,
 * and the payload can never name the account the write belongs to.
 */
final class NotificationPreferenceRulesTest extends NotificationPreferenceCase
{
    public function test_the_form_request_demands_the_whole_preference_shape(): void
    {
        $this->assertTrue(Validator::make($this->payload(), $this->rules())->passes());
        $request = $this->resolved($this->payload(), User::factory()->create());
        $request->validateResolved();

        $this->assertCount(6, $request->categories());
        $this->assertCount(4, $request->switches());
    }

    public function test_the_form_request_rejects_unknown_and_unusable_values(): void
    {
        $this->assertRejected($this->corrupt('categories', ['no_such_family' => ['cadence' => 'immediate', 'channels' => ['email' => true]]]));
        $this->assertRejected($this->corrupt('categories.examinations.cadence', 'hourly'));
        $this->assertRejected($this->corrupt('categories.examinations.channels.email', 'maybe'));
        $this->assertRejected($this->corrupt('categories.examinations.channels', ['email' => true]));
        $this->assertRejected($this->corrupt('quiet_hours.weekly_digest', 'yes please'));
    }

    public function test_a_partial_submit_is_refused_for_a_missing_family_and_a_missing_switch(): void
    {
        $missingFamily = $this->payload();
        unset($missingFamily['categories'][NotificationCategory::Security->value]);
        $this->assertRejected($missingFamily);

        $omittedSwitch = $this->payload();
        unset($omittedSwitch['quiet_hours']['weekly_digest']);
        $this->assertRejected($omittedSwitch);
    }

    public function test_an_actor_who_is_not_signed_in_is_refused_before_anything_is_written(): void
    {
        $guest = $this->resolved($this->payload(), null);

        $this->assertFalse($guest->authorize());
        try {
            $guest->validateResolved();
            $this->fail('The preference submit accepted an actor who is not signed in.');
        } catch (AuthorizationException $exception) {
            $this->assertSame('This action is unauthorized.', $exception->getMessage());
        }

        $this->assertDatabaseEmpty('notification_preferences');
        $this->assertDatabaseEmpty('notification_quiet_hours');
    }

    public function test_a_payload_naming_another_account_only_writes_the_signed_in_actor(): void
    {
        $actor = User::factory()->create();
        $other = User::factory()->create();
        $request = $this->resolved($this->payload() + ['user_id' => $other->id], $actor);
        $request->validateResolved();

        $this->assertArrayNotHasKey('user_id', $request->categories());
        $this->assertArrayNotHasKey('user_id', $request->switches());
        app(NotificationPreferences::class)->save($request->user(), $request->categories(), $request->switches());

        $this->assertSame([$actor->id], NotificationPreference::distinct()->pluck('user_id')->all());
        $this->assertSame([$actor->id], NotificationQuietHour::pluck('user_id')->all());
    }

    /**
     * A submit built the way the desk endpoint receives one, so the Form Request
     * contract is proven without depending on the route mount.
     *
     * @param  array<string, mixed>  $payload
     */
    private function resolved(array $payload, ?User $actor): UpdateNotificationPreferencesRequest
    {
        $request = UpdateNotificationPreferencesRequest::create('/admin/settings/notifications', 'PUT', $payload);
        $request->setContainer($this->app);
        $request->setRedirector($this->app->make('redirect'));
        $request->setUserResolver(fn () => $actor);

        return $request;
    }
}
