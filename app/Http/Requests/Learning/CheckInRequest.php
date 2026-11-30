<?php

namespace App\Http\Requests\Learning;

use App\Policies\StudentPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class CheckInRequest extends FormRequest
{
    public function authorize(StudentPolicy $policy): bool
    {
        return $policy->learner($this->user());
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => Str::upper(trim((string) $this->input('code')))]);
    }

    public function rules(): array
    {
        return [
            'code' => ['bail', 'required', 'string', 'max:24', 'regex:/^[A-Z0-9]+(-[A-Z0-9]+)+$/'],
        ];
    }

    public function code(): string
    {
        return (string) $this->validated('code');
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.regex' => 'Enter the session code as read out, for example CSC101-A1B2C3.',
        ];
    }
}
