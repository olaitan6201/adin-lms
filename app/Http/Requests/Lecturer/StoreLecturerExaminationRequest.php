<?php

namespace App\Http\Requests\Lecturer;

use App\Http\Requests\Assessment\DeskScheduleRequest;
use App\Models\AssessmentItem;
use App\Services\Lecturer\LecturerCbtScope;

/**
 * Scheduling a sitting from the lecturer desk. The rules, the window and the paper belong to
 * {@see DeskScheduleRequest}; what belongs to this door is that the item has to sit on an offering the
 * lecturer teaches, which is the same ownership the examination office acts under for that offering.
 */
final class StoreLecturerExaminationRequest extends DeskScheduleRequest
{
    public function authorize(LecturerCbtScope $scope): bool
    {
        $user = $this->user();

        if ($user?->lecturer === null) {
            return false;
        }

        $item = $this->named();

        if ($item !== null) {
            abort_unless($scope->teachesItem($user, $item), 404);
        }

        return true;
    }

    /**
     * The item the payload names, when it names one at all. A payload naming nothing readable is the
     * `item` rule's to answer for, so this stays a lookup rather than a failure.
     */
    private function named(): ?AssessmentItem
    {
        $id = $this->input('item');

        return is_string($id) ? AssessmentItem::find($id) : null;
    }
}
