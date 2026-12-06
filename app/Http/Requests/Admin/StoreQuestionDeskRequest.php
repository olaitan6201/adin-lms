<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Assessment\SaveQuestionRequest;

/**
 * Authoring a question from the officer desk, into either a new (course, topic) bank or one already listed.
 */
final class StoreQuestionDeskRequest extends SaveQuestionRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-admin-assessments') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->targetRules() + $this->payloadRules();
    }
}
