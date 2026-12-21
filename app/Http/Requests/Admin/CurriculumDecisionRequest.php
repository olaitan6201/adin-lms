<?php

namespace App\Http\Requests\Admin;

use App\Enums\CurriculumDecision;
use App\Enums\CurriculumStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CurriculumDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(CurriculumDecision::from($this->route('action'))->gate());
    }

    public function rules(): array
    {
        return ['status' => ['required', Rule::enum(CurriculumStatus::class)]];
    }
}
