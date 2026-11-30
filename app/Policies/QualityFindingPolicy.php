<?php

namespace App\Policies;

use App\Enums\AccountStatus;
use App\Enums\PermissionCode;
use App\Enums\QualityFindingState;
use App\Models\QualityFinding;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;

/**
 * Authorization for the one decision the QA desk takes on a finding: advancing it to the next
 * recorded state. Closing is a human act and belongs to the reviewer who raised the finding;
 * acknowledging it is open to any account holding the compliance read grant.
 */
final class QualityFindingPolicy
{
    public function __construct(private readonly ScopedAuthority $authority) {}

    public function advance(User $actor, QualityFinding $finding): bool
    {
        return $this->readsCompliance($actor) && $this->mayMove($actor, $finding);
    }

    private function mayMove(User $actor, QualityFinding $finding): bool
    {
        $next = $finding->state->next();

        if ($next === null) {
            return false;
        }

        return $next !== QualityFindingState::Resolved || $finding->raised_by === $actor->id;
    }

    private function readsCompliance(User $actor): bool
    {
        return User::query()->whereKey($actor->id)->where('status', AccountStatus::Active)->exists()
            && $this->authority->institutionAllows($actor, PermissionCode::ComplianceRead);
    }
}
