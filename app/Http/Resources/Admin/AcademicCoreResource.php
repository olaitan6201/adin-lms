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
        $totals = $data['versionTotals'] ?? [];
        $pages = $data['coursePages'];

        return [
            'links' => [
                'workspace' => route($request->route()->getName(), absolute: false),
                'structure' => $data['structure'] ? route('admin.structure', absolute: false) : null,
                'export' => route('admin.academic-core.export', absolute: false),
                'legacyCatalogue' => route('academics.curriculum.show', absolute: false),
            ],
            'courses' => $data['courses'],
            'course_total' => $data['courseTotal'],
            'course_pagination' => [
                'previous' => $this->coursePageUrl($request, $pages['previous']),
                'next' => $this->coursePageUrl($request, $pages['next']),
            ],
            'course' => $course === null ? null : ['id' => $course->id, 'name' => $course->code],
            'curricula' => $data['curricula']->map(
                fn (Curriculum $row) => $this->version($row, $totals[$row->id] ?? null),
            ),
        ];
    }

    private function coursePageUrl(Request $request, ?int $page): ?string
    {
        if ($page === null) {
            return null;
        }

        return route((string) $request->route()->getName(), ['section' => 'catalogue', 'course_page' => (string) $page], absolute: false);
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
