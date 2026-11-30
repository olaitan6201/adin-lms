<?php

namespace App\Http\Requests\Admin;

use App\Models\QualityFinding;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A reviewer's decision on one compliance finding. The reason is required because the audit row
 * is the only place the desk records why a finding moved state.
 */
final class DecideQualityFindingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $finding = $this->route('finding');

        return $finding instanceof QualityFinding && $this->user()?->can('advance', $finding) === true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }
}
