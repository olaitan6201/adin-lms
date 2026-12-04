<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Assessment\NewAssignmentRequest;

final class StoreAssignmentDeskRequest extends NewAssignmentRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-admin-assessments') === true;
    }
}
