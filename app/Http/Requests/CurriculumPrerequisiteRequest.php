<?php

namespace App\Http\Requests;

use App\Models\CurriculumCourse;
use App\Services\Academics\CurriculumPrerequisites;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Asking the register to require a course of the same version.
 *
 * The version comes from the route, so the only input is which entry is required. A course required of itself is
 * refused here, where the message can name the field the officer filled in; a longer chain that returns to it is
 * a property of the whole graph, so {@see CurriculumPrerequisites} refuses that instead.
 */
final class CurriculumPrerequisiteRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $entry = $this->route('entry');
        $itself = $entry instanceof CurriculumCourse ? $entry->id : null;

        return [
            'required_entry_id' => [
                'required',
                'uuid',
                function (string $attribute, mixed $value, Closure $fail) use ($itself): void {
                    if ($value === $itself) {
                        $fail('A course cannot be required of itself.');
                    }
                },
            ],
        ];
    }
}
