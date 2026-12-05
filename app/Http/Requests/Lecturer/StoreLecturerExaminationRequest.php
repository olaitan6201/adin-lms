<?php

namespace App\Http\Requests\Lecturer;

use App\Http\Requests\Assessment\DeskScheduleRequest;
use App\Policies\AssessmentItemPolicy;

/**
 * Scheduling a sitting from the lecturer desk. Releasing and configuring results stays with the
 * examination permission; the controller confirms the item belongs to an offering this lecturer teaches.
 */
final class StoreLecturerExaminationRequest extends DeskScheduleRequest
{
    public function authorize(): bool
    {
        return $this->user()?->lecturer !== null
            && app(AssessmentItemPolicy::class)->examOfficer($this->user());
    }
}
