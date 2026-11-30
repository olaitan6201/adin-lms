<?php

namespace Tests\Feature\Admin;

use App\Enums\NotificationCategory;
use App\Http\Requests\Admin\Settings\UpdateNotificationPreferencesRequest;
use App\Models\AuthSession;
use App\Models\User;
use App\Services\Notifications\NotificationPreferenceCatalogue as Copy;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Shared fixtures for the notification settings desk tests: a whole-shape
 * preference payload as the desk submits it, the service write behind it, and a
 * request that carries an authenticated actor the way every desk endpoint does.
 */
abstract class NotificationPreferenceCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * @param  array<string, array{cadence?: string, channels?: array<string, bool>}>  $categories
     * @param  array<string, bool>  $switches
     * @param  array<string, bool>|null  $channels
     * @return array<string, mixed>
     */
    protected function payload(array $categories = [], array $switches = [], ?array $channels = null): array
    {
        $families = [];
        foreach (NotificationCategory::cases() as $case) {
            $families[$case->value] = [
                'cadence' => $categories[$case->value]['cadence'] ?? Copy::DEFAULT_CADENCE->value,
                'channels' => $channels
                    ?? $categories[$case->value]['channels']
                    ?? Copy::DEFAULT_CHANNELS[$case->value],
            ];
        }

        return [
            'categories' => $families,
            'quiet_hours' => array_merge(Copy::DEFAULT_SWITCHES, $switches),
        ];
    }

    /**
     * @param  array<string, array{cadence?: string, channels?: array<string, bool>}>  $categories
     * @param  array<string, bool>  $switches
     * @param  array<string, bool>|null  $channels
     * @return array<string, mixed>
     */
    protected function save(User $user, array $categories = [], array $switches = [], ?array $channels = null): array
    {
        $payload = $this->payload($categories, $switches, $channels);
        app(NotificationPreferences::class)->save($user, $payload['categories'], $payload['quiet_hours']);

        return $payload;
    }

    /** @param array<string, mixed> $value */
    protected function corrupt(string $key, array|string|bool $value): array
    {
        $payload = $this->payload();
        data_set($payload, $key, $value);

        return $payload;
    }

    /** @param array<string, mixed> $payload */
    protected function assertRejected(array $payload): void
    {
        $this->assertFalse(Validator::make($payload, $this->rules())->passes());
        $this->expectException(ValidationException::class);
        Validator::make($payload, $this->rules())->validate();
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return (new UpdateNotificationPreferencesRequest)->rules();
    }

    /** @param array<string, mixed> $attributes */
    protected function authSession(User $user, string $token, array $attributes = []): AuthSession
    {
        return AuthSession::forceCreate($attributes + [
            'user_id' => $user->id,
            'token_digest' => hash('sha256', $token),
            'last_seen' => now(),
            'expires_at' => now()->addHour(),
        ]);
    }

    /**
     * A request as the desk endpoint receives one: a live session token and the
     * authenticated actor resolved from it.
     */
    protected function requestAs(User $actor, string $token, ?string $agent = null): Request
    {
        $request = Request::create('/admin/settings/notifications', 'GET', server: ['HTTP_USER_AGENT' => (string) $agent]);
        $session = $this->app['session']->driver();
        $session->put('security.token', $token);
        $request->setLaravelSession($session);
        $request->setUserResolver(fn () => $actor);

        return $request;
    }
}
