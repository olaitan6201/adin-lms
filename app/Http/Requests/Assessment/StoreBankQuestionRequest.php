<?php

namespace App\Http\Requests\Assessment;

/**
 * Filing a new question from the offering-scoped bank page. The course comes from the offering in the
 * route, so the payload names either a new bank topic or one bank already on that course.
 */
final class StoreBankQuestionRequest extends SaveQuestionRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->targetRules(course: false) + $this->payloadRules();
    }
}
