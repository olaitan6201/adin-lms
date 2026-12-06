<?php

namespace App\Http\Requests\Lecturer;

use App\Http\Requests\Assessment\SaveQuestionRequest;

/**
 * Authoring a question from the lecturer desk. The lecturer profile is the only gate here; the controller
 * revalidates that the new bank's course, or the chosen bank, belongs to an offering this lecturer teaches.
 */
final class StoreLecturerQuestionRequest extends SaveQuestionRequest
{
    public function authorize(): bool
    {
        return $this->user()?->lecturer !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->targetRules() + $this->payloadRules();
    }
}
