<?php

namespace App\Http\Requests\Admin;

use App\Enums\AccountStatus;
use App\Enums\RoleCode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AccountSearchRequest extends FormRequest
{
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
            'q' => 'nullable|string|max:191',
            'status' => ['nullable', Rule::in(array_column(AccountStatus::cases(), 'value'))],
            'role' => ['nullable', Rule::in(array_column(RoleCode::cases(), 'value'))],
            'account' => 'nullable|uuid',
            'student' => 'nullable|uuid',
        ];
    }

    /** @return array{status: ?AccountStatus, role: ?RoleCode} */
    public function facets(): array
    {
        $status = $this->validated('status');

        return [
            'status' => $status === null ? null : AccountStatus::from($status),
            'role' => isset($this->validated()['role']) ? RoleCode::from($this->validated('role')) : null,
        ];
    }
}
