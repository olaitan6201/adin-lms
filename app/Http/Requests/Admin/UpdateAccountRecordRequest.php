<?php

namespace App\Http\Requests\Admin;

use App\Enums\RoleCode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAccountRecordRequest extends FormRequest
{
    private const IDLE_OPTIONS = [15, 30, 60, 120];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['sometimes', 'nullable', 'email', 'max:191'],
            'role' => ['sometimes', 'nullable', 'string', Rule::enum(RoleCode::class)->except(RoleCode::SuperAdmin)],
            'reference' => ['nullable', 'string', 'max:191'],
            'idle_minutes' => ['sometimes', 'nullable', 'integer', Rule::in(self::IDLE_OPTIONS)],
        ];
    }
}
