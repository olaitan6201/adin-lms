<?php

namespace App\Http\Resources\Admin;

use App\Enums\RoleCode;
use App\Models\RoleGrant;
use App\Services\Admin\PeopleDeskReadModel;
use App\Services\Lookups\OfferingLabels;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the people desk account register. The desk eager loads the grants and
 * their scope references, so nothing here may touch a relation lazily.
 */
final class AccountSummaryResource extends JsonResource
{
    private bool $exposeRoles = false;

    private string $lastActive = '';

    public function withRoles(bool $expose = true): static
    {
        $this->exposeRoles = $expose;

        return $this;
    }

    public function withLastActive(?string $elapsed): static
    {
        $this->lastActive = $elapsed ?? '';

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
            'unit' => $this->unit(),
            'identifier' => $this->lecturer?->staff_number ?? $this->student?->matric_number ?? $this->email,
            'staff_id' => $this->lecturer?->staff_number ?? $this->student?->matric_number,
            'mfa' => $this->roleGrants->contains(fn (RoleGrant $grant): bool => PeopleDeskReadModel::requiresMfa($grant->role->code)),
            'last_active' => $this->lastActive,
            'idle_minutes' => $this->idle_timeout_minutes,
            'status_href' => route('accounts.status', $this->id, false),
            $this->mergeWhen($this->exposeRoles, [
                'roles' => $roles,
            ]),
        ];
    }

    /** The faculty, department or offering the account's authority is anchored to, if it has one. */
    private function unit(): ?string
    {
        foreach ($this->roleGrants as $grant) {
            $scope = $grant->accessScope;
            $named = $scope?->faculty?->name ?? $scope?->department?->name
                ?? ($scope?->offering !== null ? OfferingLabels::label($scope->offering) : null);

            if ($named !== null && $named !== '') {
                return $named;
            }
        }

        return $this->roleGrants->isNotEmpty() ? 'Institution-wide' : null;
    }
}
