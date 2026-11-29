<?php

namespace App\Http\Requests\Admin;

use App\Enums\PermissionCode;
use App\Http\Requests\Learning\LessonRequest;
use App\Policies\LearningPolicy;
use App\Services\Authority\ScopedAuthority;

/**
 * Reuses the lecturer lesson rules for the admin library desk, where authority is institutional
 * rather than a teaching allocation.
 */
final class ContentLessonRequest extends LessonRequest
{
    public function authorize(LearningPolicy $policy): bool
    {
        return $this->user() !== null
            && app(ScopedAuthority::class)->institutionAllows($this->user(), PermissionCode::CurriculumEdit);
    }
}
