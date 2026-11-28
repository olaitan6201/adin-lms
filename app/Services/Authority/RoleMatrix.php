<?php

namespace App\Services\Authority;

use App\Enums\PermissionCode;
use App\Enums\RoleCode;

final class RoleMatrix
{
    /** @return list<array{code:string, scope:string, permissions:list<string>}> */
    public static function rows(): array
    {
        return array_map(fn (RoleCode $role): array => [
            'code' => $role->value,
            'scope' => $role->scope()->value,
            'permissions' => array_map(
                fn (PermissionCode $permission): string => $permission->value,
                RoleCatalogue::permissions($role),
            ),
        ], RoleCode::cases());
    }
}
