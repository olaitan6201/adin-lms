<?php

namespace App\Http\Requests\Admin;

use App\Models\AcademicSession;
use App\Models\EntryCohort;
use App\Services\Assessment\GradeBoundaryRows;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edits the grade scale of one admission set (an academic session), or the override one entry
 * cohort carries inside it. The shape is checked here; the service also refuses a scale that does
 * not start at zero.
 */
final class GradeBoundaryScaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-admin-assessments') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'session' => ['required', 'uuid', Rule::exists('academic_sessions', 'id')],
            'cohort' => [
                'nullable', 'uuid', Rule::exists('entry_cohorts', 'id'),
                Rule::exists('curriculum_adoption_decisions', 'entry_cohort_id')
                    ->where('academic_session_id', $this->input('session')),
                Rule::requiredIf(fn (): bool => $this->input('action') === 'remove-override'),
            ],
            'action' => ['nullable', Rule::in(['remove-override'])],
            'boundaries' => [
                Rule::requiredIf(fn (): bool => $this->input('action') !== 'remove-override'),
                'array', 'min:1', 'max:'.GradeBoundaryRows::MAX_ROWS,
            ],
            'boundaries.*.minimum' => 'required|decimal:0,8|between:0,100|distinct',
            'boundaries.*.grade' => 'required|string|max:30|distinct',
            'boundaries.*.points' => 'required|decimal:0,8|between:0,100',
        ];
    }

    public function academicSession(): AcademicSession
    {
        return AcademicSession::query()->findOrFail((string) $this->validated('session'));
    }

    public function cohort(): ?EntryCohort
    {
        $id = $this->validated('cohort');

        return $id === null ? null : EntryCohort::query()->findOrFail((string) $id);
    }

    public function removingOverride(): bool
    {
        return $this->input('action') === 'remove-override';
    }

    /** @return list<array{minimum: string, grade: string, points: string}> */
    public function boundaries(): array
    {
        return array_map(
            fn (array $row): array => [
                'minimum' => (string) $row['minimum'],
                'grade' => trim((string) $row['grade']),
                'points' => (string) $row['points'],
            ],
            (array) $this->validated('boundaries'),
        );
    }
}
