<?php

namespace App\Http\Requests\Admin;

use App\Models\AcademicSession;
use App\Models\EntryCohort;
use App\Services\Assessment\GradeBoundaryRows;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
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
            'cohort' => array_merge(
                ['nullable', 'uuid', Rule::exists('entry_cohorts', 'id')],
                $this->adoptionRules(),
                [Rule::requiredIf(fn (): bool => $this->input('action') === 'remove-override')],
            ),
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

    /**
     * The tie that keeps a cohort's override inside the set being edited.
     *
     * A failed rule only excuses the attribute it belongs to, so the `uuid` guard on `session` does not stop
     * this clause from running while `cohort` is checked, and the set is read raw here. The column is typed on
     * a server database, which answers a malformed identifier with a failed statement rather than a missing
     * row, so the clause is composed only for a value that could be a set. A value that is not one is already
     * refused by the `session` rules, and the desk answers 422 for the field that was actually wrong.
     *
     * @return list<mixed>
     */
    private function adoptionRules(): array
    {
        $session = $this->input('session');

        if (! is_string($session) || ! Str::isUuid($session)) {
            return [];
        }

        return [Rule::exists('curriculum_adoption_decisions', 'entry_cohort_id')->where('academic_session_id', $session)];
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
