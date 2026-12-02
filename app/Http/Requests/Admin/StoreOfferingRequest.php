<?php

namespace App\Http\Requests\Admin;

use App\Models\Offering;
use App\Services\Academics\OfferingLifecycle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Registers a course offering by hand on the delivery desk. Every value is either chosen from a
 * scoped lookup or from a server-owned set and revalidated here. Neither the registrar reference nor
 * the section label is asked for: {@see OfferingIntake()} takes the next free label and mints the
 * reference from the course, term and that label.
 */
final class StoreOfferingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Offering::class) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'curriculum_course_id' => ['required', 'uuid', 'exists:curriculum_courses,id'],
            'semester_id' => ['required', 'uuid', 'exists:semesters,id'],
            'delivery_mode' => ['required', Rule::in(OfferingLifecycle::MODES)],
        ];
    }

    /** @return array{curriculum_course_id: string, semester_id: string, delivery_mode: string} */
    public function preparation(): array
    {
        return [
            'curriculum_course_id' => (string) $this->validated('curriculum_course_id'),
            'semester_id' => (string) $this->validated('semester_id'),
            'delivery_mode' => (string) $this->validated('delivery_mode'),
        ];
    }
}
