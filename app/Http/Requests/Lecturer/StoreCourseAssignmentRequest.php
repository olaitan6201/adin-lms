<?php

namespace App\Http\Requests\Lecturer;

use App\Http\Requests\Assessment\NewAssignmentRequest;

/**
 * The scoped course desk authorises the offering and the item in its controller, where the route
 * offering can be compared with the item's gradebook before the policy answers.
 */
final class StoreCourseAssignmentRequest extends NewAssignmentRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }
}
