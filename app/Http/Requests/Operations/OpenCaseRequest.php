<?php

namespace App\Http\Requests\Operations;

use App\Enums\PrivacyCaseKind;
use App\Services\Operations\PrivacyReferenceOptions;
use Illuminate\Validation\Rule;

final class OpenCaseRequest extends CaseReferenceRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['reference'][] = Rule::unique('privacy_case_files', 'reference');

        return $rules + [
            'kind' => ['required', Rule::enum(PrivacyCaseKind::class)],
            'subject_id' => ['nullable', 'required_unless:kind,breach', 'uuid', PrivacyReferenceOptions::subjectRule($this->user())],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'subject_id.required_unless' => 'Choose the affected account from the search results.',
            'subject_id.uuid' => 'Choose the affected account from the search results.',
            'subject_id.exists' => 'Choose the affected account from the search results. A case cannot name your own account.',
        ];
    }
}
