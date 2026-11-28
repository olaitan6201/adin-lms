<?php

namespace App\Http\Requests\Admin;

use App\Enums\Assessment\ItemKind;
use App\Http\Requests\Assessment\AssignmentSetupRequest;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use Illuminate\Validation\Validator;

final class StoreAssignmentDeskRequest extends AssignmentSetupRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-admin-assessments') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'item' => ['required', 'uuid', 'exists:assessment_items,id'],
            'title' => ['required', 'string', 'max:191'],
        ] + parent::rules();
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $item = AssessmentItem::find($this->input('item'));
            if ($item?->kind !== ItemKind::Assignment) {
                $validator->errors()->add('item', 'Choose an assessment item of the assignment kind.');

                return;
            }

            if (Assignment::where('item_id', $item->id)->exists()) {
                $validator->errors()->add('item', 'That item already has assignment settings.');
            }
        }];
    }
}
