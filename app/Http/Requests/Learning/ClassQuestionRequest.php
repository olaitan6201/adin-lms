<?php

namespace App\Http\Requests\Learning;

use App\Policies\ClassQuestionPolicy;
use Illuminate\Foundation\Http\FormRequest;

final class ClassQuestionRequest extends FormRequest
{
    public function authorize(ClassQuestionPolicy $policy): bool
    {
        if ($this->user() === null) {
            return false;
        }
        $session = $this->route('session');
        $question = $this->route('question');
        abort_if($question !== null && $question->class_id !== $session->id, 404);

        return $policy->write($this->user(), $this->route('offering'), $session, $this->isMethod('PATCH'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [$this->isMethod('PATCH') ? 'answer' : 'body' => ['required', 'string', 'max:2000']];
    }
}
