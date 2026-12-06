<?php

namespace App\Http\Requests\Assessment;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The question payload a desk or a bank page saves. A revision carries neither bank nor topic: the
 * question stays in the bank it was authored in, so those keys are not validated and never reach the
 * authoring service. Requests that file a new question extend this and merge targetRules() in.
 */
class SaveQuestionRequest extends FormRequest
{
    use QuestionPayload;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->payloadRules();
    }
}
