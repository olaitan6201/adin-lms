<?php

namespace App\Http\Resources\Admin;

use App\Enums\CurriculumStatus;
use App\Models\AcademicPathway;
use App\Models\Curriculum;
use Brick\Math\BigDecimal;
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
                'export' => route('admin.academic-core.export', $this->exportFilters($data['courseFilters'] ?? []), absolute: false),
                'legacyCatalogue' => route('academics.curriculum.show', absolute: false),
                'programmeOptions' => route('admin.academic-core.programmes', absolute: false),
                'specialisationOptions' => route('admin.academic-core.specialisations', absolute: false),
            ],
            'courses' => $data['courses'],
            'course_total' => $data['courseTotal'],
            'course_pagination' => [
                'previous' => $this->coursePageUrl($request, $pages['previous']),
                'next' => $this->coursePageUrl($request, $pages['next']),
                'current' => $pages['current'],
                'last' => $pages['last'],
                'from' => $pages['from'],
                'to' => $pages['to'],
            ],
            'course' => $course === null ? null : [
                'id' => $course->id,
                'name' => $course->code,
                'definition' => $data['courseDefinition'],
                'revision' => $data['courseRevision'] === null ? null
                    : CourseRevisionSelectionResource::make($data['courseRevision'])->resolve($request),
            ],
            'course_filters' => $data['courseFilters'],
            'course_filter_options' => $data['courseFilterOptions'],
            'version' => $this->versionDetail($data['versionDetail'], $request),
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

        $query = $request->query();
        unset($query['course'], $query['revision'], $query['version'], $query['course_page']);
        $query['section'] = 'catalogue';
        $query['course_page'] = (string) $page;

        return route((string) $request->route()->getName(), $query, absolute: false);
    }

    /**
     * The download carries the facets the table is currently filtered by.
     *
     * @param  array{q?: string|null, level?: string|null, semester?: int|null, requirement?: string|null}  $filters
     * @return array<string, int|string>
     */
    private function exportFilters(array $filters): array
    {
        return array_filter(
            $filters,
            fn (int|string|null $value): bool => $value !== null && $value !== '',
        );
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
        $pathway = $version->academicPathway;
        $programme = $pathway->programme;
        $specialization = $pathway->specialization;

        return [
            'id' => $version->id,
            'name' => self::curriculumName($version),
            'code' => $programme->code,
            'programme' => $programme->name,
            'pathway' => $specialization->name,
            'pathway_code' => "{$specialization->department->code}/{$specialization->code}",
            'level' => self::levelSpan($totals['levels'] ?? []),
            'levels' => $totals['levels'] ?? [],
            'units' => $totals['units'] ?? '0',
            'version' => (int) $version->version,
            'status' => $version->status->value,
            'approved' => $version->approved_at?->timezone(config('app.timezone'))->format('d M Y'),
        ];
    }

    private function versionDetail(?array $detail, Request $request): ?array
    {
        if ($detail === null) {
            return null;
        }

        $version = $detail['version'];
        $pathway = $version->academicPathway;
        $programme = $pathway->programme;
        $specialization = $pathway->specialization;
        $totals = $detail['totals'];

        return [
            'id' => $version->id,
            'programme' => $programme->name,
            'programme_code' => $programme->code,
            'specialisation' => $specialization->name,
            'specialisation_code' => "{$specialization->department->code}/{$specialization->code}",
            'department' => $specialization->department->name,
            'version' => (int) $version->version,
            'status' => $version->status->value,
            'framework_revision' => $version->framework_revision,
            'approved' => $version->approved_at?->timezone(config('app.timezone'))->format('d M Y'),
            'approved_by' => $version->approvedBy?->full_name,
            'actions' => [
                'review' => $version->status === CurriculumStatus::Draft && $request->user()->can('edit-academic-core')
                    ? route('academics.curriculum.decision', [$version, 'review'], false) : null,
                'approve' => $version->status === CurriculumStatus::Reviewed && $request->user()->can('approve-academic-core')
                    ? route('academics.curriculum.decision', [$version, 'approve'], false) : null,
            ],
            'levels' => self::levelSpan($totals['levels']),
            'units' => $totals['units'],
            'courses' => collect($detail['assignments'])->map(fn (object $row): array => [
                'id' => $row->course_id,
                'code' => $row->code,
                'title' => $row->revision_title ?: ($row->title ?: 'Untitled course'),
                'revision' => $row->revision_number === null ? null : (int) $row->revision_number,
                'href' => $row->revision_id === null ? null
                    : route('admin.academic-core', ['course' => $row->course_id, 'revision' => $row->revision_id], false),
                'level' => $row->level_label,
                'semester' => $row->semester_position === null ? null : (int) $row->semester_position,
                'category' => $row->category,
                'credits' => self::credits($row->credits),
            ])->all(),
        ];
    }

    private static function credits(mixed $value): string
    {
        return (string) BigDecimal::of((string) $value)->strippedOfTrailingZeros();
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
