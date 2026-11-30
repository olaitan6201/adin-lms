<?php

namespace App\Policies;

use App\Enums\PermissionCode;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;

/**
 * Recording an institutional date is an operations act, so it carries the same
 * institution-wide authority the session monitor and the administration desk use.
 */
final class CalendarEventPolicy
{
    public function __construct(private readonly ScopedAuthority $authority) {}

    public function create(User $actor): bool
    {
        return $this->authority->institutionAllows($actor, PermissionCode::OperationsManage);
    }
}
