<?php

namespace App\Models;

use App\Enums\RoleCode;

class Role extends DomainModel
{
    protected $table = 'roles';

    protected function casts(): array
    {
        return ['code' => RoleCode::class];
    }
}
