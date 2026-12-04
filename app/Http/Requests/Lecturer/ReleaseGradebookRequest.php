<?php

namespace App\Http\Requests\Lecturer;

use App\Policies\AssessmentItemPolicy;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Releasing a lecturer gradebook sheet. Publication is the examination-officer authority the
 * single-grade review uses, so a plain lecturer may open the desk but never release results.
 */
final class ReleaseGradebookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null
            && app(AssessmentItemPolicy::class)->examOfficer($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
