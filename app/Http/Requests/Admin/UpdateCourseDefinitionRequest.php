<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateCourseDefinitionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'credits' => 'required|numeric|decimal:0,8|gt:0|max:9999',
            'description' => 'required|string|max:10000',
            'level_id' => 'required|uuid|exists:academic_levels,id',
            'semester_position' => 'required|integer|between:1,99',
        ];
    }
}
