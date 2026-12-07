<?php

namespace App\Http\Requests\Assessment;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The window a sitting runs in and the paper it carries: the banks the questions were picked from, the
 * total marks obtainable and each chosen question with the mark the author set for it.
 *
 * The shuffle settings carry the names the shared control posts them under, so a desk cannot quietly accept
 * a key the drawer no longer sends.
 *
 * Questions are authored in a bank and never on the scheduling form, and the desk no longer fills a paper
 * by itself: the lecturer names the questions, so a row carrying question text, pinning a revision,
 * weighting a random pick or supplying a slot list is refused here rather than quietly ignored. The attempt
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
            'shuffle_choices' => 'nullable|boolean',
            'shuffle_questions' => 'nullable|boolean',
            'banks' => 'required|array|min:1|max:200',
            'banks.*' => 'required|uuid|distinct',
            'obtainable' => 'required|numeric|decimal:0,2|gt:0|max:1000',
            'paper' => 'required|array|min:1|max:200',
            'paper.*.question' => 'required|uuid|distinct',
            'paper.*.points' => 'required|numeric|decimal:0,2|gt:0|max:1000',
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
            'banks.required' => 'Choose the question banks this paper was built from.',
            'banks.*.uuid' => 'Choose the question banks this paper was built from.',
            'banks.*.distinct' => 'Choose each question bank once.',
            'obtainable.required' => 'Set the total marks this paper can reach.',
            'obtainable.numeric' => 'Set the total marks this paper can reach in figures.',
            'obtainable.decimal' => 'The total obtainable takes at most two decimals.',
            'obtainable.gt' => 'The total obtainable is more than zero.',
            'obtainable.max' => 'The total obtainable is at most 1000 marks.',
            'paper.required' => 'Choose the questions this sitting asks and the marks each carries.',
            'paper.*.question.required' => 'Choose the questions this sitting asks and the marks each carries.',
            'paper.*.question.uuid' => 'Choose the questions from the banks of this course.',
            'paper.*.question.distinct' => 'Ask each question once.',
            'paper.*.points.required' => 'Set the marks each question on this paper carries.',
            'paper.*.points.numeric' => 'Set the marks each question carries in figures.',
            'paper.*.points.decimal' => 'A question mark takes at most two decimals.',
            'paper.*.points.gt' => 'A question on this paper is worth more than zero marks.',
            'paper.*.points.max' => 'A question cannot be worth more than the total obtainable.',
            'max_attempts.prohibited' => 'A scheduled sitting is attempted once.',
            'questions.prohibited' => 'Author questions in their bank; the sitting carries the ones you choose.',
            'selections.prohibited' => 'Choose the questions this sitting asks and the marks each carries.',
            'slots.prohibited' => 'Choose the questions this sitting asks and the marks each carries.',
            'draws.prohibited' => 'Set the mark of each question you choose.',
        ];
    }
}
