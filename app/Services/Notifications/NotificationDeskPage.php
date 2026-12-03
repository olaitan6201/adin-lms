<?php

namespace App\Services\Notifications;

use App\Enums\NotificationCadence;
use App\Enums\NotificationCategory;
use App\Enums\NotificationChannel;
use App\Enums\PermissionCode;
use App\Http\Resources\Notifications\NotificationPreferenceCategoryResource;
use App\Http\Resources\Notifications\SignedInDeviceResource;
use App\Services\Authority\ScopedAuthority;
use App\Services\Notifications\NotificationPreferenceCatalogue as Copy;
use App\Services\Notifications\PreferenceProfile as Profile;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Assembles the notification settings desk: prototype sections, the effective
 * per-account preferences and the sessions the account is signed in on.
 */
final class NotificationDeskPage
{
    public function __construct(
        private NotificationPreferences $preferences,
        private SignedInDevices $devices,
        private ScopedAuthority $authority,
    ) {}

    /** @return array<string, mixed> */
    public function read(Request $request): array
    {
        $user = $request->user();
        $profile = $this->preferences->profileFor($user);
        $sessions = $this->authority->institutionAllows($user, PermissionCode::OperationsManage);
        $desk = Str::beforeLast((string) $request->route()?->getName(), '.');

        return [
            'context' => str_starts_with($desk, 'guardian.') ? 'guardian' : 'admin',
            'email' => $user->email,
            'saved' => $profile->saved,
            'flash' => $request->session()->get('status'),
            'categories' => NotificationPreferenceCategoryResource::collection($this->categories($profile))
                ->resolve($request),
            'quietHours' => $this->quietHours($profile),
            'devices' => SignedInDeviceResource::collection($this->devices->list($user, $request))->resolve($request),
            'canSignOutDevices' => $sessions,
            'sessionsUrl' => $sessions ? route('profile.edit', absolute: false) : null,
            'actions' => [
                'save' => route($desk.'.update', absolute: false),
                'test' => route($desk.'.test', absolute: false),
                'devices' => route($desk.'.devices.destroy', absolute: false),
            ],
        ];
    }

    /**
     * One row per prototype notice family: the effective selections and whether the
     * portal can deliver on each channel. Public so the transport contract is
     * assertable at the desk boundary without a mounted route.
     *
     * @return list<array{category: NotificationCategory, label: string, description: string, cadence: NotificationCadence, channels: list<array{channel: NotificationChannel, enabled: bool, delivered: bool}>}>
     */
    public function categories(Profile $profile): array
    {
        return array_map(
            fn (array $row): array => [
                'category' => $row['category'],
                'label' => $row['label'],
                'description' => $row['description'],
                'cadence' => $profile->cadence($row['category']),
                'channels' => array_map(
                    fn (NotificationChannel $channel): array => [
                        'channel' => $channel,
                        'enabled' => $profile->channelEnabled($row['category'], $channel),
                        'delivered' => ChannelTransport::has($channel),
                    ],
                    NotificationChannel::cases(),
                ),
            ],
            Copy::CATEGORIES,
        );
    }

    /** @return array<string, mixed> */
    private function quietHours(Profile $profile): array
    {
        return [
            'enabled' => $profile->quietHours,
            'from' => $profile->quietFrom,
            'to' => $profile->quietTo,
            'switches' => array_map(
                fn (array $switch): array => $switch + ['checked' => $profile->switchState($switch['key'])],
                Copy::SWITCHES,
            ),
        ];
    }
}
