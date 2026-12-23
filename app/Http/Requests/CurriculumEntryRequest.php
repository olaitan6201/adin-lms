<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The fields the curriculum editor defines for one course of a version.
 *
 * `code` arrives only while the course is being assigned, because it names the catalogue record the entry
 * points at: an entry already made cannot be repointed by editing its title row, which would silently
 * re-assign the credits, outcomes and prerequisites collected under the old course.
 */
final class CurriculumEntryRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => [$this->route('entry') === null ? 'required' : 'prohibited', 'string', 'max:191'],
            'title' => 'required|string|max:191',
            'credits' => 'required|numeric|decimal:0,8|gt:0|max:9999',
            'description' => 'required|string|max:10000',
            'outline' => 'required|string|max:32000',
            'level_id' => 'required|uuid|exists:academic_levels,id',
            'semester_position' => 'required|integer|between:1,99',
            'compulsory' => 'required|boolean',
        ];
    }
}
