<?php

namespace App\Http\Requests;

use App\Services\Academics\OutcomeMappingEditing;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The two ends of an outcome link. Which version each belongs to is the record's business, not the form's:
 * {@see OutcomeMappingEditing} refuses a pair that straddles versions.
 */
final class OutcomeMappingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'course_outcome_id' => ['required', 'uuid', 'exists:course_outcomes,id'],
            'programme_outcome_id' => ['required', 'uuid', 'exists:programme_outcomes,id'],
        ];
    }
}
