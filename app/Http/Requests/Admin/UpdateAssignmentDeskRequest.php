<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Assessment\AssignmentSetupRequest;

final class UpdateAssignmentDeskRequest extends AssignmentSetupRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-admin-assessments') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['title' => ['required', 'string', 'max:191']] + parent::rules();
    }
}
