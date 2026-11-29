<?php

namespace App\Http\Requests\Admin;

use App\Enums\PermissionCode;
use App\Services\Authority\ScopedAuthority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Scheduled visibility and download permission for an existing resource. Changing access never
 * creates a content revision, so it is kept separate from the revision writer.
 */
final class ContentAccessRequest extends FormRequest
{
    public function authorize(ScopedAuthority $authority): bool
    {
        return $this->user() !== null
            && $authority->institutionAllows($this->user(), PermissionCode::CurriculumEdit);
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
