<?php

namespace App\Http\Requests\Assessment;

use App\Policies\AssessmentItemPolicy;
use Illuminate\Foundation\Http\FormRequest;

class SubmissionReturnRequest extends FormRequest
{
    public function authorize(AssessmentItemPolicy $access): bool
    {
        return $access->administers($this->user(), $this->route('version')->submission->assignment->item);
    }

    public function rules(): array
    {
        return ['script' => AssessmentUpload::RULE];
    }
}
