<?php

namespace App\Http\Resources\Admin;

use App\Services\Lookups\OfferingLabels;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AccountGrantResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $grant = $this->resource['grant'];
        $scope = $grant->accessScope;

        return [
            'id' => $grant->id,
            'revoke_href' => route('accounts.access.revoke', [$grant->user_id, $grant->id], absolute: false),
            'role' => $grant->role->code->value,
            'scope' => $scope->faculty?->name
                ?? $scope->department?->name
                ?? ($scope->offering ? OfferingLabels::label($scope->offering) : null)
                ?? 'Institution',
            'permissions' => $this->resource['permissions'],
        ];
    }
}
