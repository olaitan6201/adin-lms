<?php

namespace App\Policies;

use App\Enums\AccountStatus;
use App\Enums\PermissionCode;
use App\Models\Offering;
use App\Models\TeachingAllocation;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;

final class ClassroomRecordingPolicy
{
    public function __construct(private ScopedAuthority $authority) {}

    public function view(User $actor, Offering $offering): bool
    {
        return $actor->status === AccountStatus::Active
            && $this->authority->canAccessAdminWorkspace($actor)
            && $actor->can('view-admin-content');
    }

    public function update(User $actor, Offering $offering): bool
    {
        if ($actor->status !== AccountStatus::Active) {
            return false;
        }

        if ($this->view($actor, $offering) && $this->authority->institutionAllows($actor, PermissionCode::CurriculumEdit)) {
            return true;
        }

        return TeachingAllocation::query()
            ->where('offering_id', $offering->id)
            ->whereHas('lecturer', fn ($lecturer) => $lecturer->where('user_id', $actor->id))
            ->exists();
    }
}
