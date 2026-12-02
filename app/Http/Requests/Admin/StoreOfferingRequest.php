<?php

namespace App\Http\Requests\Admin;

use App\Models\Offering;
use App\Services\Academics\OfferingIntake;
use App\Services\Academics\OfferingLifecycle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Registers a course offering by hand on the delivery desk. The reference is typed because it is
 * the upstream identifier the registrar feed will later replay against; every other value is
 * either chosen from a scoped lookup or from a server-owned set and revalidated here.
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
            'external_offering_id' => ['required', 'string', 'max:128', 'regex:'.OfferingIntake::REFERENCE, 'unique:offerings,external_offering_id'],
            'curriculum_course_id' => ['required', 'uuid', 'exists:curriculum_courses,id'],
            'semester_id' => ['required', 'uuid', 'exists:semesters,id'],
            'section' => ['required', Rule::in(OfferingIntake::sections())],
            'delivery_mode' => ['required', Rule::in(OfferingLifecycle::MODES)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'section.in' => 'Choose one of the institutional section labels.',
        ];
    }

    public function reference(): string
    {
        return trim((string) $this->validated('external_offering_id'));
    }

    /** @return array{curriculum_course_id: string, semester_id: string, section: string, delivery_mode: string} */
    public function preparation(): array
    {
        return [
            'curriculum_course_id' => (string) $this->validated('curriculum_course_id'),
            'semester_id' => (string) $this->validated('semester_id'),
            'section' => trim((string) $this->validated('section')),
            'delivery_mode' => (string) $this->validated('delivery_mode'),
        ];
    }
}
