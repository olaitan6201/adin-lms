<?php

namespace App\Policies;

use App\Enums\AccountStatus;
use App\Enums\PermissionCode;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;

/**
 * Authorization for the QA desk's two recorded actions. Both are institution-scoped and both
 * require the compliance read grant: a reviewer may prove and report a rule, never publish,
 * grade or release a result.
 */
final class QualityRunPolicy
{
    public function __construct(private readonly ScopedAuthority $authority) {}

    public function run(User $actor): bool
    {
        return $this->readsCompliance($actor);
    }

    public function export(User $actor): bool
    {
        return $this->readsCompliance($actor);
    }

    private function readsCompliance(User $actor): bool
    {
        return User::query()->whereKey($actor->id)->where('status', AccountStatus::Active)->exists()
            && $this->authority->institutionAllows($actor, PermissionCode::ComplianceRead);
    }
}
