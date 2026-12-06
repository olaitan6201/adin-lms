<?php

namespace App\Http\Requests\Assessment;

use App\Enums\Assessment\ItemKind;
use App\Enums\Assessment\RoundingRule;
use App\Models\Gradebook;
use App\Models\Offering;
use App\Policies\AssessmentItemPolicy;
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
 * The gradebook policy payload. An examination officer submits the course's items directly; a lecturer
 * submits one percentage per enabled component and nothing else — the assignments a component covers are
 * the assignment records on the course, so they are never named or weighted here.
 */
class GradebookSetupRequest extends FormRequest
{
    public function authorize(GradebookPolicyAccess $access, AssessmentItemPolicy $items): bool
    {
        $offering = $this->route('offering');
        if (! $offering instanceof Offering
            || ! $access->allows($this->user(), $offering, Gradebook::where('offering_id', $offering->id)->first())) {
            return false;
        }

        $user = $this->user();
        $components = $this->input('components');

        return $user !== null
            && ($items->examOfficer($user) || (is_array($components) && $components !== []));
    }

    public function rules(): array
    {
        return [
            'rounding' => ['required_without:components', Rule::enum(RoundingRule::class)->except(RoundingRule::None)],
            'boundaries' => 'array|min:1|max:40',
            'boundaries.*.minimum' => 'required|decimal:0,8|between:0,100|distinct',
            'boundaries.*.grade' => 'required|string|max:30',
            'items' => 'required_without:components|array|min:1|max:100',
            'items.*.id' => ['nullable', 'uuid'],
            'items.*.title' => 'required|string|max:191',
            'items.*.kind' => ['required', Rule::enum(ItemKind::class)],
            'items.*.weight' => 'required|decimal:0,8|between:0,100',
            'items.*.maximum' => 'required|decimal:0,8|gt:0|max:1000000',
            'items.*.rubric' => 'nullable|string|max:10000',
            'items.*.criteria' => 'nullable|array|min:1|max:50',
            'items.*.criteria.*.title' => 'required|string|max:191',
            'items.*.criteria.*.description' => 'nullable|string|max:5000',
            'items.*.criteria.*.levels' => 'required|array|min:2|max:20',
            'items.*.criteria.*.levels.*.label' => 'required|string|max:100',
            'items.*.criteria.*.levels.*.points' => 'required|decimal:0,8|between:0,1000000',
            'items.*.criteria.*.levels.*.description' => 'nullable|string|max:5000',
            'components' => 'nullable|array|min:1|max:5',
            'components.*.key' => ['required', 'string', Rule::in(ComponentPresets::keys()), 'distinct'],
            'components.*.weight' => 'required|decimal:0,8|between:0,100',
            'components.*.items' => 'prohibited',
            'reason' => 'nullable|string|max:2000',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'components.*.items.prohibited' => 'A component covers the assignment records on the course, so the setup only sets its percentage.',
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

            $offering = $this->route('offering');
            $exists = $offering instanceof Offering && Gradebook::where('offering_id', $offering->id)->exists();
            if ($exists && blank($validator->getData()['reason'] ?? null)) {
                $validator->errors()->add('reason', 'Explain why the approved policy is being amended.');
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
