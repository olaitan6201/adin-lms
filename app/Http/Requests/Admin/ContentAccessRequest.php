<?php

namespace App\Http\Requests\Admin;

use App\Enums\PermissionCode;
use App\Models\Offering;
use App\Policies\LearningPolicy;
use App\Services\Authority\ScopedAuthority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Scheduled visibility and download permission for an existing resource. Changing access never
 * creates a content revision, so it is kept separate from the revision writer. An institutional
 * curriculum editor or the lecturer allocated to the offering may change it.
 */
final class ContentAccessRequest extends FormRequest
{
    public function authorize(ScopedAuthority $authority, LearningPolicy $policy): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        if ($authority->institutionAllows($user, PermissionCode::CurriculumEdit)) {
            return true;
        }

        $offering = $this->route('offering');

        return $offering instanceof Offering && $policy->allocated($user->id, $offering);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'download_allowed' => ['required', 'boolean'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date', Rule::when($this->filled('opens_at'), 'after:opens_at')],
        ];
    }
}
