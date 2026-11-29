<?php

namespace App\Http\Requests\Admin;

use App\Enums\Assessment\ItemKind;
use App\Http\Requests\Assessment\ExamSetupRequest;
use App\Models\AssessmentItem;
use App\Models\Examination;
use Illuminate\Validation\Validator;

final class StoreExaminationDeskRequest extends ExamSetupRequest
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
