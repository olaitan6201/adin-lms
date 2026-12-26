<?php

namespace App\Http\Requests;

use App\Services\Academics\OutcomeStatementEditing;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The single line the curriculum editor is writing as an outcome of a version.
 *
 * `statement` is a text column, so the ceiling is the desk's rather than the schema's: an outcome is the line a
 * coverage map, a QA report and a transcript each quote, and a paragraph-long one of those stops being quotable.
 * Which version or entry the statement belongs to arrives in the path, and {@see OutcomeStatementEditing}
 * refuses a path that names a record of another version.
 */
final class OutcomeStatementRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'statement' => ['required', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $statement = $this->input('statement');
        if (is_string($statement)) {
            $this->merge(['statement' => trim($statement)]);
        }
    }
}
