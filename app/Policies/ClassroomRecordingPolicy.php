<?php

namespace App\Policies;

use App\Enums\AccountStatus;
use App\Enums\PermissionCode;
use App\Models\Offering;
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
        return $this->view($actor, $offering)
            && $this->authority->institutionAllows($actor, PermissionCode::CurriculumEdit);
    }
}
