<?php

namespace App\Http\Requests\Admin;

use App\Enums\PermissionCode;
use App\Services\Academics\OfferingLifecycle;
use App\Services\Authority\ScopedAuthority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PrepareOfferingRequest extends FormRequest
{
    public function authorize(ScopedAuthority $authority): bool
    {
        return $authority->institutionAllows($this->user(), PermissionCode::OfferingsManage);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'curriculum_course_id' => ['required', 'uuid', 'exists:curriculum_courses,id'],
            'semester_id' => ['required', 'uuid', 'exists:semesters,id'],
            'section' => ['required', 'string', 'max:191'],
            'delivery_mode' => ['required', Rule::in(OfferingLifecycle::MODES)],
        ];
    }
}
