<?php

namespace App\Http\Requests\Lecturer;

use App\Http\Requests\Assessment\SaveQuestionRequest;
use App\Policies\AssessmentItemPolicy;

/**
 * Authoring a question from the lecturer desk. Holding the examination permission is the officer
 * gate; the controller still revalidates that the named course is one this lecturer teaches.
 */
final class StoreLecturerQuestionRequest extends SaveQuestionRequest
{
    public function authorize(): bool
    {
        return $this->user()?->lecturer !== null
            && app(AssessmentItemPolicy::class)->examOfficer($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['course' => ['required', 'uuid', 'exists:courses,id']] + parent::rules();
    }
}
