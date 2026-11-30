<?php

namespace App\Http\Resources\Notifications;

use App\Enums\NotificationCadence;
use App\Enums\NotificationCategory;
use App\Enums\NotificationChannel;
use App\Services\Notifications\NotificationPreferenceCatalogue as Copy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One notice family as the settings desk presents it: prototype copy plus the
 * effective channel and digest selections, serialized as enum wire values. A
 * channel the portal cannot deliver on is marked unavailable and carries the copy
 * that says so, so the desk never renders it as a working switch.
 */
final class NotificationPreferenceCategoryResource extends JsonResource
{
    /**
     * @param  array{category: NotificationCategory, label: string, description: string, cadence: NotificationCadence, channels: list<array{channel: NotificationChannel, enabled: bool, delivered: bool}>}  $resource
     */
    public function toArray(Request $request): array
    {
        $category = $this->resource['category'];

        return [
            'id' => $category->value,
            'label' => $this->resource['label'],
            'description' => $this->resource['description'],
            'cadence' => $this->resource['cadence']->value,
            'digest' => Copy::CADENCE_LABELS[$this->resource['cadence']->value],
            'channels' => array_map(fn (array $channel): array => $this->channel($channel), $this->resource['channels']),
            'produced' => in_array($category->value, NotificationCategory::producedValues(), true),
        ];
    }

    /**
     * @param  array{channel: NotificationChannel, enabled: bool, delivered: bool}  $channel
     * @return array<string, mixed>
     */
    private function channel(array $channel): array
    {
        $label = Copy::CHANNEL_LABELS[$channel['channel']->value];

        return [
            'id' => $channel['channel']->value,
            'label' => $label,
            'enabled' => $channel['enabled'],
            'available' => $channel['delivered'],
            'notice' => $channel['delivered'] ? null : sprintf(Copy::TRANSPORT_UNAVAILABLE, $label),
        ];
    }
}
