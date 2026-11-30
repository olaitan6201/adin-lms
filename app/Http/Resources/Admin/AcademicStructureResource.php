<?php

namespace App\Http\Resources\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class AcademicStructureResource extends JsonResource
{
    /** The kinds the desk's editors create or correct; levels and semester windows are listed, not authored, here. */
    private const array EDITED = ['faculties', 'departments', 'programmes', 'sessions'];

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $fields = [
            'faculties' => ['id', 'code', 'name', 'dean_names'],
            'departments' => [
                'id', 'code', 'name', 'faculty_id', 'hod_names', 'programme_count',
                'active_lecturer_count', 'active_imported_student_count',
            ],
            'programmes' => ['id', 'code', 'name', 'department_id', 'units'],
            'levels' => ['id', 'label'],
            'sessions' => ['id', 'label', 'starts_on', 'ends_on'],
            'semesters' => ['id', 'session_id', 'position', 'starts_on', 'ends_on'],
        ];
        $props = [];
        $metrics = $this->resource['metrics'];
        foreach ($fields as $kind => $keys) {
            $props[$kind] = $this->resource[$kind]
                ->map(fn (Model $record): array => Arr::only(
                    $record->attributesToArray() + ($metrics['facets'][$kind][$record->getKey()] ?? []),
                    $keys,
                ))
                ->all();
        }
        foreach (self::EDITED as $kind) {
            $props['actions'][$kind] = route('admin.structure.store', $kind, false);
        }
        foreach (['template', 'columns', 'preview', 'store'] as $step) {
            $props['import'][$step] = route("admin.structure.import.$step", absolute: false);
        }
        $props['student_count_session'] = $metrics['student_count_session'];
        $props['health'] = $metrics['health'];

        return $props;
    }
}
