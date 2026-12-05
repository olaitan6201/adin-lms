<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Assessment\DeskScheduleRequest;

final class StoreExaminationDeskRequest extends DeskScheduleRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-admin-assessments') === true;
    }
}
