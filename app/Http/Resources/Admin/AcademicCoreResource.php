<?php

namespace App\Http\Resources\Admin;

use App\Models\AcademicPathway;
use App\Models\Curriculum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AcademicCoreResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->resource;
        $course = $data['course'];
        $curriculum = $data['curriculum'];
        $totals = $data['versionTotals'] ?? [];

        return [
            'edit' => $data['edit'],
            'approve' => $data['approve'],
            'links' => [
                'workspace' => route($request->route()->getName(), absolute: false),
                'structure' => $data['structure'] ? route('admin.structure', absolute: false) : null,
                'legacyCatalogue' => route('academics.curriculum.show', absolute: false),
            ],
            'departments' => $data['departments']->map(fn ($row) => ['id' => $row->id, 'name' => "$row->name ($row->code)"]),
            'levels' => $data['levels']->map(fn ($row) => ['id' => $row->id, 'name' => $row->label]),
            'courses' => $data['courses'],
            'pathways' => $data['pathways']->map(fn (AcademicPathway $row) => ['id' => $row->id, 'name' => self::pathwayName($row)]),
            'sessions' => $data['sessions']->map(fn ($row) => ['id' => $row->id, 'name' => $row->label]),
            'cohorts' => $data['cohorts']->map(fn ($row) => ['id' => $row->id, 'name' => "$row->label ($row->code)"]),
            'course' => $course === null ? null : AcademicCoreCourseResource::make($course)->resolve($request),
            'curricula' => $data['curricula']->map(
                fn (Curriculum $row) => $this->version($row, $totals[$row->id] ?? null),
            ),
            'curriculum' => $curriculum === null ? null : AcademicCoreCurriculumResource::make($curriculum)->resolve($request),
            'actions' => AcademicCoreActionsResource::make([
                'course' => $course,
                'curriculum' => $curriculum,
                'courses' => $data['courses'],
            ])->resolve($request),
            'flash' => $request->session()->get('status'),
        ];
    }

    public static function curriculumName(Curriculum $version): string
    {
        return self::pathwayName($version->academicPathway)." · v{$version->version}";
    }

    /**
     * One row of the Curriculum versions table: programme identity, level span,
     * units, the version number, its approval state and approval date.
     *
     * @param  array{units: string, levels: list<string>}|null  $totals
     * @return array<string, mixed>
     */
    private function version(Curriculum $version, ?array $totals): array
    {
        $programme = $version->academicPathway->programme;

        return [
            'id' => $version->id,
            'name' => self::curriculumName($version),
            'code' => $programme->code,
            'programme' => $programme->name,
            'level' => self::levelSpan($totals['levels'] ?? []),
            'units' => $totals['units'] ?? '0',
            'version' => (int) $version->version,
            'status' => $version->status->value,
            'approved' => $version->approved_at?->timezone(config('app.timezone'))->format('d M Y'),
        ];
    }

    /**
     * @param  list<string>  $levels  Level labels ordered by programme level position.
     */
    private static function levelSpan(array $levels): string
    {
        $first = $levels[0] ?? 'Not assigned';

        if (count($levels) < 2) {
            return $first;
        }

        return implode('–', [$first, $levels[array_key_last($levels)]]);
    }

    private static function pathwayName(AcademicPathway $pathway): string
    {
        $programme = $pathway->programme;
        $specialization = $pathway->specialization;

        return "$specialization->name ({$specialization->department->code}/$specialization->code) · $programme->name ($programme->code)";
    }
}
