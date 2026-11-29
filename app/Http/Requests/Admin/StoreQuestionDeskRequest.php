<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Assessment\SaveQuestionRequest;

final class StoreQuestionDeskRequest extends SaveQuestionRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-admin-assessments') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['course' => ['required', 'uuid', 'exists:courses,id']] + parent::rules();
    }
}
