<?php

namespace App\Http\Requests\Admin;

use App\Enums\PermissionCode;
use App\Services\Authority\ScopedAuthority;
use Illuminate\Foundation\Http\FormRequest;

final class StoreInstitutionAnnouncementRequest extends FormRequest
{
    public function authorize(ScopedAuthority $authority): bool
    {
        return $this->user() !== null
            && $authority->institutionAllows($this->user(), PermissionCode::AccountsManage);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:10000']];
    }
}
