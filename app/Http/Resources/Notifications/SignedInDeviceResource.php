<?php

namespace App\Http\Resources\Notifications;

use App\Enums\DeviceSessionState;
use App\Models\AuthSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One signed-in session in the notification settings device list.
 */
final class SignedInDeviceResource extends JsonResource
{
    /**
     * @param  array{session: AuthSession, state: DeviceSessionState, device: string}  $resource
     */
    public function toArray(Request $request): array
    {
        $session = $this->resource['session'];

        return [
            'id' => $session->id,
            'reference' => 'Session '.substr($session->id, -8),
            'device' => $this->resource['device'],
            'state' => $this->resource['state']->value,
            'lastActivity' => $session->last_seen?->toIso8601String(),
            'validUntil' => $session->expires_at?->toIso8601String(),
        ];
    }
}
