<?php

namespace App\Http\Requests\Learning;

use App\Enums\Learning\LessonActivityType;
use App\Policies\LearningPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LessonRequest extends FormRequest
{
    public function authorize(LearningPolicy $policy): bool
    {
        return $policy->allocated($this->user()->id, $this->route('offering'));
    }

    public function rules(): array
    {
        return [
            'title' => 'required|string|max:191',
            'published' => 'required|boolean',
            'body' => 'nullable|string|max:250000',
            'activity_type' => ['nullable', Rule::enum(LessonActivityType::class)],
            'duration_minutes' => 'nullable|integer|min:1|max:1440',
            'prerequisite_id' => 'nullable|uuid',
            'position' => [
                'required',
                'integer',
                'min:1',
                'max:100000',
                Rule::unique('modules')
                    ->where('offering_id', $this->route('offering')->id)
                    ->ignore($this->route('lesson')?->id),
            ],
            'opens_at' => 'nullable|date',
            'closes_at' => ['nullable', 'date', Rule::when($this->filled('opens_at'), 'after:opens_at')],
        ];
    }
}
