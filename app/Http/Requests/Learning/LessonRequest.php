<?php

namespace App\Http\Requests\Learning;

use App\Enums\Learning\LessonActivityType;
use App\Enums\Learning\LessonKind;
use App\Policies\LearningPolicy;
use App\Services\Learning\ConcurrentEditGuard;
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
            'kind' => ['nullable', Rule::enum(LessonKind::class)],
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
            'expected_revision' => 'nullable|integer|min:1',
        ];
    }

    /**
     * The kind the desk chose for this lesson, or null when the save carries no choice. Publication has its own
     * field, so the storage spelling of a draft kind is never accepted as input.
     */
    public function kind(): ?LessonKind
    {
        return LessonKind::tryFrom((string) $this->validated('kind'));
    }

    /**
     * The lesson revision the editor's form was rendered from. A caller that sends none has nothing to
     * defend, so the writer lets it through instead of refusing a save it cannot date.
     */
    public function expectedRevision(): ?int
    {
        return ConcurrentEditGuard::token($this->validated('expected_revision'));
    }
}
