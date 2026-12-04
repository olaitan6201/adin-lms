<?php

namespace App\Http\Requests\Lecturer;

use App\Http\Requests\Assessment\AssignmentSetupRequest;

final class UpdateCourseAssignmentRequest extends AssignmentSetupRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['title' => ['required', 'string', 'max:191']] + parent::rules();
    }
}
