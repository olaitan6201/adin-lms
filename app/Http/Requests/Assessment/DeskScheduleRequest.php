<?php

namespace App\Http\Requests\Assessment;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\Examination;
use Illuminate\Validation\Validator;

/**
 * The desk form that schedules a sitting on an unconfigured examination item. Both desks authorise
 * their own audience and revalidate the record scope; the item rules belong to the assessment domain.
 */
abstract class DeskScheduleRequest extends ExamSetupRequest
{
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
            if ($item?->kind !== ItemKind::Exam) {
                $validator->errors()->add('item', 'Choose an assessment item of the examination kind.');

                return;
            }

            if (Examination::where('item_id', $item->id)->exists()) {
                $validator->errors()->add('item', 'That item already has an examination.');
            }
        }];
    }
}
