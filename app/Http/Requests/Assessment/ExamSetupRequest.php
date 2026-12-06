<?php

namespace App\Http\Requests\Assessment;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExamSetupRequest extends FormRequest
{
    use QuestionPayload;

    /**
     * The payload sits one level down here, so the figure canonicalisation runs per authored row.
     */
    protected function prepareForValidation(): void
    {
        $rows = $this->input('questions');

        if (is_array($rows)) {
            $this->merge([
                'questions' => array_map(
                    fn (mixed $row): mixed => is_array($row) ? $this->canonicalFigures($row) : $row,
                    $rows,
                ),
            ]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'opens_at' => 'required|date',
            'closes_at' => 'required|date|after:opens_at',
            'duration_seconds' => 'required|integer|between:1,86400',
            'max_attempts' => 'required|integer|between:1,100',
            'shuffle' => 'nullable|boolean',
            'questions' => ['required_without_all:selections,draws', Rule::prohibitedIf(fn (): bool => $this->hasAny(['selections', 'draws'])), 'array', 'min:1', 'max:200'],
            'selections' => ['required_without_all:questions,draws', Rule::prohibitedIf(fn (): bool => $this->has('questions')), 'array', 'min:1', 'max:200'],
            'draws' => 'sometimes|array|min:1|max:200',
            'draws.*.bank_id' => 'required|uuid',
            'draws.*.points' => 'required|decimal:0,8|gt:0|max:1000000',
            'selections.*.version_id' => ['required', 'uuid'],
            'selections.*.points' => 'required|decimal:0,8|gt:0|max:1000000',
            'questions.*.topic' => 'required|string|max:191',
            'questions.*.points' => 'required|decimal:0,8|gt:0|max:1000000',
            'questions.*.draw' => 'nullable|boolean',
            // The authored rows only carry payload rules when the setup authors a question rather than
            // selecting or drawing one; an absent row set must not fail on its kind and text.
        ] + ($this->filled('questions') ? $this->payloadRules('questions.*.') : []);
    }
}
