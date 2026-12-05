<?php

namespace App\Http\Requests\Lecturer;

use App\Http\Requests\Assessment\SaveQuestionRequest;

/**
 * Revising a banked question from the lecturer desk. The lecturer profile is the only gate here; the
 * controller confirms the question's own bank belongs to a course this lecturer teaches.
 */
final class UpdateLecturerQuestionRequest extends SaveQuestionRequest
{
    public function authorize(): bool
    {
        return $this->user()?->lecturer !== null;
    }
}
