<?php

namespace App\Http\Requests\Lecturer;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The course desk's assignment creation door. The offering is the one named in the route, so the
 * controller authorises the teaching ownership against it before the item is written; the request only
 * carries the two values the lecturer chooses.
 */
final class StoreCourseAssignmentItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:191'],
            'maximum' => ['required', 'decimal:0,8', 'gt:0', 'max:1000000'],
        ];
    }
}
