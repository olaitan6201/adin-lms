<?php

namespace App\Http\Requests\Operations;

use App\Services\Operations\PrivacyCases;

/**
 * Names the receipt the officer picked from the approval lookup. The receipt must still belong to the
 * bound subject, have been recorded by a different officer and sit inside the approval window;
 * {@see PrivacyCases::execute()} revalidates those on the locked row.
 */
final class ExecutePrivacyApprovalRequest extends SubjectActionRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'approval' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return parent::messages() + [
            'approval.uuid' => 'Choose an approval receipt recorded by another officer for this account.',
        ];
    }

    /** @return array<string, string> */
    protected function references(): array
    {
        return parent::references() + ['approval' => 'the approval receipt'];
    }
}
