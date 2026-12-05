<?php

namespace App\Http\Requests\Lecturer;

use App\Http\Requests\Assessment\DeskScheduleRequest;

/**
 * Scheduling a sitting from the lecturer desk. The lecturer profile is the only gate here; the controller
 * confirms the item belongs to an offering this lecturer teaches, which is the same ownership the
 * examination office acts under for that offering.
 */
final class StoreLecturerExaminationRequest extends DeskScheduleRequest
{
    public function authorize(): bool
    {
        return $this->user()?->lecturer !== null;
    }
}
