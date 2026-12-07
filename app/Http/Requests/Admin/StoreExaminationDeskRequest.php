<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Assessment\DeskScheduleRequest;

/**
 * Scheduling a sitting from the officer desk. The item, the window, the banks and the paper are revalidated
 * by {@see DeskScheduleRequest} on the same terms the lecturer desk posts them, because both doors read the
 * one scheduling drawer. Which items an officer may schedule is the controller's, under the examination
 * permission.
 */
final class StoreExaminationDeskRequest extends DeskScheduleRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-admin-assessments') === true;
    }
}
