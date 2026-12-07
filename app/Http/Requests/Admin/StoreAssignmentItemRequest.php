<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The admin desk's assignment creation door: the course is chosen from the scoped gradebook lookup and
 * the desk supplies only the title and the maximum. The item is created here and configured afterwards
 * on the same desk, so nothing in this payload may be trusted beyond the offering's existence.
 */
final class StoreAssignmentItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-admin-assessments') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'offering' => ['required', 'uuid', 'exists:offerings,id'],
            'title' => ['required', 'string', 'max:191'],
            'maximum' => ['required', 'decimal:0,8', 'gt:0', 'max:1000000'],
        ];
    }
}
