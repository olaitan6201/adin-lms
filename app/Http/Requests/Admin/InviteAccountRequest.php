<?php

namespace App\Http\Requests\Admin;

use App\Enums\RoleCode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The invite user drawer: a staff invitation for a role that is never a student
 * or super-admin, with a scope reference for the roles that carry one.
 */
class InviteAccountRequest extends FormRequest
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
            'email' => ['required', 'email', 'max:191'],
            'full_name' => ['required', 'string', 'max:191'],
            'role' => ['required', 'string', Rule::enum(RoleCode::class)->except([RoleCode::SuperAdmin, RoleCode::Student])],
            'reference' => ['nullable', 'string', 'max:191'],
        ];
    }
}
