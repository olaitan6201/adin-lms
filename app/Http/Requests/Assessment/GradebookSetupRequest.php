<?php

namespace App\Http\Requests\Assessment;

use App\Models\Gradebook;
use App\Models\Offering;
use App\Services\Assessment\AssessmentPolicy;
use App\Services\Assessment\ComponentPresets;
use App\Services\Assessment\GradebookPolicyAccess;
use App\Services\Assessment\GradebookSetScales;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * The gradebook component setup. A lecturer submits one percentage per enabled component and nothing else:
 * the assignments a component covers are the assignment records on the course, so they are never named or
 * weighted here, and the grade scale is the versioned scale of the admission sets the roster belongs to.
 */
class GradebookSetupRequest extends FormRequest
{
    public function authorize(GradebookPolicyAccess $access): bool
    {
        $offering = $this->route('offering');
        $components = $this->input('components');

        return $offering instanceof Offering
            && $access->allows($this->user(), $offering, Gradebook::where('offering_id', $offering->id)->first())
            && is_array($components) && $components !== [];
    }

    public function rules(): array
    {
        return [
            'components' => 'required|array|min:1|max:5',
            'components.*.key' => ['required', 'string', Rule::in(ComponentPresets::keys()), 'distinct'],
            'components.*.weight' => 'required|decimal:0,8|between:0,100',
            'components.*.items' => 'prohibited',
            'items' => 'prohibited',
            'boundaries' => 'prohibited',
            'rounding' => 'prohibited',
            'reason' => 'prohibited',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'components.*.items.prohibited' => 'A component covers the assignment records on the course, so the setup only sets its percentage.',
            'items.prohibited' => 'Assessment records are opened on the assignment and examination desks, not by the gradebook setup.',
            'boundaries.prohibited' => 'The grade scale comes from the admission sets the roster belongs to.',
            'rounding.prohibited' => 'The gradebook rounds to two decimal places of a percentage.',
            'reason.prohibited' => 'An activated gradebook keeps its policy, so the setup has nothing to explain.',
        ];
    }

    /** @return list<callable(Validator):void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            try {
                AssessmentPolicy::normalize(
                    $validator->getData(),
                    $this->setScales(),
                    Gradebook::where('offering_id', $this->route('offering')?->id)->first(),
                );
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $key => $messages) {
                    $validator->errors()->add($key, $messages[0]);
                }
            }
        }];
    }

    private function setScales(): ?array
    {
        $offering = $this->route('offering');

        return $offering instanceof Offering
            ? app(GradebookSetScales::class)->forValidation($offering)
            : null;
    }

    protected function failedValidation(ValidatorContract $validator): void
    {
        if (! $this->expectsJson()) {
            throw new ValidationException($validator, back()->withErrors($validator));
        }

        parent::failedValidation($validator);
    }
}
