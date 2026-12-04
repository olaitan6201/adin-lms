<?php

namespace App\Http\Requests\Admin;

use App\Services\Assessment\GradeBoundaryScale;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Edits the institution grade scale the examination officer owns. The shape is checked here; the
 * service also refuses a scale that does not start at zero.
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
            'boundaries' => 'required|array|min:1|max:'.GradeBoundaryScale::MAX_ROWS,
            'boundaries.*.minimum' => 'required|decimal:0,8|between:0,100|distinct',
            'boundaries.*.grade' => 'required|string|max:30|distinct',
            'boundaries.*.points' => 'required|decimal:0,8|between:0,100',
        ];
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
