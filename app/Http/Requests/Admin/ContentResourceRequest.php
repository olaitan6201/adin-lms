<?php

namespace App\Http\Requests\Admin;

use App\Enums\PermissionCode;
use App\Http\Requests\Learning\RevisionRequest;
use App\Policies\LearningPolicy;
use App\Services\Authority\ScopedAuthority;

/**
 * Reuses the lecturer revision rules, including private upload validation, for the admin library desk.
 */
final class ContentResourceRequest extends RevisionRequest
{
    public function authorize(LearningPolicy $policy): bool
    {
        return $this->user() !== null
            && app(ScopedAuthority::class)->institutionAllows($this->user(), PermissionCode::CurriculumEdit);
    }
}
