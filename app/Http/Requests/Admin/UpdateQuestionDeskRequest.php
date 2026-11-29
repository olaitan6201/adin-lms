<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Assessment\SaveQuestionRequest;

final class UpdateQuestionDeskRequest extends SaveQuestionRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-admin-assessments') === true;
    }
}
