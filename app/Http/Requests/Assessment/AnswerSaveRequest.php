<?php

namespace App\Http\Requests\Assessment;

use Illuminate\Foundation\Http\FormRequest;

class AnswerSaveRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'revision' => 'required|integer|min:0',
            'answer' => ['present', 'nullable', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value === null) {
                    return;
                }

                if (is_string($value) && mb_strlen($value) <= 100000) {
                    return;
                }

                if (is_array($value) && count($value) <= 20) {
                    $this->rejectSpilledEntries($value, $fail);

                    return;
                }

                $fail('The answer must be text or a per-item map.');
            }],
        ];
    }

    /**
     * A map answer is slot or item labels against short texts, whether it matches pairs or fills gaps.
     *
     * @param  array<array-key, mixed>  $answer
     */
    private function rejectSpilledEntries(array $answer, \Closure $fail): void
    {
        foreach ($answer as $key => $value) {
            $shortText = is_string($key) && is_string($value) && mb_strlen($key) <= 191 && mb_strlen($value) <= 191;

            if (! $shortText) {
                $fail('The answer map is invalid.');

                return;
            }
        }
    }
}
