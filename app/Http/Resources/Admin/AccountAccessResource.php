<?php

namespace App\Http\Resources\Admin;

use App\Enums\ReferenceKind;
use App\Enums\RoleCode;
use App\Models\AuthSession;
use App\Models\RoleGrant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AccountAccessResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $details = $this->resource;
        // The setup super-admin account is not an assignable option in the desk.
        $roles = array_map(
            fn (RoleCode $role): array => [
                'code' => $role->value,
                'scope' => $role->scope()->value,
            ],
            array_values(array_filter(
                RoleCode::cases(),
                fn (RoleCode $role): bool => $role !== RoleCode::SuperAdmin,
            )),
        );

        $grants = $details['grants']->map(function (RoleGrant $grant) use ($details): array {
            $permissions = $details['permissions']->get($grant->role_id, collect());

            return ['grant' => $grant, 'permissions' => $permissions->pluck('code')];
        });

        $records = AccountGrantResource::collection($grants);

        $currentDigest = hash('sha256', (string) $request->session()->get('security.token'));

        return [
            'account' => [
                'id' => $details['account']->id,
                'full_name' => $details['account']->full_name,
                'email' => $details['account']->email,
                'idle_minutes' => $details['account']->idle_timeout_minutes,
            ],
            'editable' => $details['editable'],
            'roles' => $roles,
            'grants' => $records->resolve($request),
            'sessions' => $details['sessions']->map(fn (AuthSession $session): array => [
                'id' => $session->id,
                'seen' => $session->last_seen?->diffForHumans(['short' => true, 'parts' => 1]) ?? '',
                'expires' => $session->expires_at?->timezone($request->user()->timezone ?? config('app.timezone'))
                    ->format('M j, H:i'),
                'current' => $session->token_digest === $currentDigest,
                'revoke_href' => route('security.sessions.revoke', $session->id, absolute: false),
            ])->all(),
            'session_count' => $details['session_count'],
            'grants_href' => route('accounts.access.grant', $details['account']->id, absolute: false),
            'record_href' => route('accounts.record', $details['account']->id, absolute: false),
            'reference_hrefs' => $details['editable']
                ? collect(ReferenceKind::cases())->mapWithKeys(fn (ReferenceKind $kind): array => [
                    $kind->value => route('accounts.access.references', [
                        'account' => $details['account']->id,
                        'kind' => $kind->value,
                    ], absolute: false),
                ])->all()
                : null,
        ];
    }
}
