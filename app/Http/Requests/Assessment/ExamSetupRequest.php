<?php

namespace App\Http\Requests\Assessment;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The window a sitting runs in and the question banks its paper draws from.
 *
 * Questions are authored in a bank and never on the scheduling form: the drawing service fills the paper
 * from the named banks and the attempt records what it drew, so a row naming a revision, filling a slot
 * list, weighting a draw or carrying question text is refused here rather than quietly ignored. The attempt
 * count belongs to the service for the same reason — a scheduled sitting is attempted once.
 */
class ExamSetupRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'opens_at' => 'required|date',
            'closes_at' => 'required|date|after:opens_at',
            'duration_seconds' => 'required|integer|between:1,86400',
            'shuffle' => 'nullable|boolean',
            'shuffle_questions' => 'nullable|boolean',
            'banks' => 'required|array|min:1|max:200',
            'banks.*' => 'required|uuid|distinct',
            'max_attempts' => 'prohibited',
            'questions' => 'prohibited',
            'selections' => 'prohibited',
            'slots' => 'prohibited',
            'draws' => 'prohibited',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'banks.required' => 'Choose the question banks this sitting draws from.',
            'banks.*.uuid' => 'Choose the question banks this sitting draws from.',
            'banks.*.distinct' => 'Choose each question bank once.',
            'max_attempts.prohibited' => 'A scheduled sitting is attempted once.',
            'questions.prohibited' => 'Author questions in their bank; the sitting draws from it.',
            'selections.prohibited' => 'Choose the banks to draw from; the desk picks the questions.',
            'slots.prohibited' => 'Choose the banks to draw from; the desk fills the paper.',
            'draws.prohibited' => 'Choose the banks to draw from; the desk weights the paper.',
        ];
    }
}
