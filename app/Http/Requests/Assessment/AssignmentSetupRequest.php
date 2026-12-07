<?php

namespace App\Http\Requests\Assessment;

use App\Services\Assessment\AssessmentPolicy;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignmentSetupRequest extends FormRequest
{
    /** @var list<string> */
    private const TIMESTAMPS = ['opens_at', 'due_at', 'closes_at'];

    public function rules(): array
    {
        return [
            'title' => 'sometimes|string|max:191',
            'instructions' => 'required|string|max:30000',
            'rubric' => 'nullable|string|max:10000',
            'criteria' => 'nullable|array|min:1|max:'.AssessmentPolicy::MAX_CRITERIA,
            'criteria.*.title' => 'required|string|max:191',
            'criteria.*.description' => 'nullable|string|max:5000',
            'criteria.*.levels' => 'required|array|min:2|max:'.AssessmentPolicy::MAX_LEVELS,
            'criteria.*.levels.*.label' => 'required|string|max:100',
            'criteria.*.levels.*.points' => 'required|decimal:0,8|between:0,1000000',
            'criteria.*.levels.*.description' => 'nullable|string|max:5000',
            'opens_at' => 'required|date',
            'due_at' => 'required|date|after_or_equal:opens_at',
            'closes_at' => 'required|date|after_or_equal:due_at',
            'formats' => 'required|array|min:1',
            'formats.*' => ['required', 'distinct', Rule::in(AssessmentUpload::FORMATS)],
            'max_bytes' => 'required|integer|between:1,20971520',
            'reference' => AssessmentUpload::RULE,
            'editable' => 'nullable|boolean',
            'group_work' => 'nullable|boolean',
            'allow_late' => 'nullable|boolean',
            'issue_receipt' => 'nullable|boolean',
            'return_marked_script' => 'nullable|boolean',
            'allow_comment_thread' => 'nullable|boolean',
            'show_rubric_before_submission' => 'nullable|boolean',
            'late_penalty' => [
                'nullable',
                'integer',
                'between:0,100',
                Rule::requiredIf(fn (): bool => $this->boolean('allow_late')),
            ],
        ];
    }

    /**
     * The browser submits instants in the editor's local offset. Rewriting them as application-timezone
     * wall times keeps the ordered rules and the stored column on one clock, while plain wall times
     * that already belong to the application timezone pass through unchanged.
     */
    protected function prepareForValidation(): void
    {
        $timezone = (string) config('app.timezone');
        $normalised = [];

        foreach (self::TIMESTAMPS as $field) {
            $value = $this->input($field);

            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            try {
                $instant = CarbonImmutable::parse($value, $timezone);
            } catch (InvalidFormatException) {
                continue;
            }

            $normalised[$field] = $instant->setTimezone($timezone)->format('Y-m-d H:i:s');
        }

        $this->merge($normalised);
    }
}
