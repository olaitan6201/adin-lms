<?php

namespace App\Http\Requests\Lecturer;

use App\Http\Requests\Assessment\SaveQuestionRequest;
use App\Policies\AssessmentItemPolicy;

/**
 * Revising a banked question from the lecturer desk: the same officer gate as a new question, and the
 * controller confirms the question's own bank belongs to a course this lecturer teaches.
 */
final class UpdateLecturerQuestionRequest extends SaveQuestionRequest
{
    public function authorize(): bool
    {
        return $this->user()?->lecturer !== null
            && app(AssessmentItemPolicy::class)->examOfficer($this->user());
    }
}
