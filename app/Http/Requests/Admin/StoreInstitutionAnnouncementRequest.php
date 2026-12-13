<?php

namespace App\Http\Requests\Admin;

use App\Enums\PermissionCode;
use App\Http\Requests\Community\CommunityBodyRequest;
use App\Services\Authority\ScopedAuthority;

final class StoreInstitutionAnnouncementRequest extends CommunityBodyRequest
{
    public function authorize(ScopedAuthority $authority): bool
    {
        return $this->user() !== null
            && $authority->institutionAllows($this->user(), PermissionCode::AccountsManage);
    }
}
