<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AcademicCoreRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('view-academic-core') === true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'course' => ['nullable', 'uuid'],
            'version' => ['nullable', 'uuid'],
            'course_page' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:100'],
            'level' => ['nullable', 'string', 'max:191'],
            'semester' => ['nullable', 'integer', 'min:1', 'max:12'],
            'requirement' => ['nullable', Rule::in(['core', 'elective', 'general_studies'])],
        ];
    }
}
