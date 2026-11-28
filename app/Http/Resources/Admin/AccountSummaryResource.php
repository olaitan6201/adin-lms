<?php

namespace App\Http\Resources\Admin;

use App\Enums\RoleCode;
use App\Models\RoleGrant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AccountSummaryResource extends JsonResource
{
    private bool $exposeRoles = false;

    public function withRoles(bool $expose = true): static
    {
        $this->exposeRoles = $expose;

        return $this;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $roles = $this->roleGrants
            ->map(fn (RoleGrant $grant): array => [
                'code' => $grant->role->code->value,
                'scope' => $grant->role->code->scope()->value,
            ])
            ->values();
        $privileged = $this->roleGrants->contains(
            fn (RoleGrant $grant): bool => in_array($grant->role->code, [
                RoleCode::SuperAdmin,
                RoleCode::IctAdmin,
                RoleCode::InstitutionalAdmin,
            ], true),
        );

        return [
            'id' => $this->id,
            'email' => $this->email,
            'full_name' => $this->full_name,
            'status' => $this->status->value,
            'privileged' => $privileged,
            'status_href' => route('accounts.status', $this->id, false),
            $this->mergeWhen($this->exposeRoles, [
                'roles' => $roles,
                'access_href' => route('accounts.access', $this->id, false),
            ]),
        ];
    }
}
