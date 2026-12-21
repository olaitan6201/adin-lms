<?php

namespace App\Services\Academics;

use App\Enums\PermissionCode;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

final class AcademicCorePage
{
    public function __construct(
        private ScopedAuthority $authority,
        private AcademicCoreCatalogue $catalogue,
        private AcademicCoreVersionDetail $versionDetail,
        private CourseRevisionSelection $revisionSelection,
    ) {}

    public function read(
        User $actor,
        ?string $courseId,
        ?int $coursePage = null,
        array $courseFilters = [],
        ?string $versionId = null,
        ?string $revisionId = null,
    ): array {
        $edit = $this->authority->institutionAllows($actor, PermissionCode::CurriculumEdit);
        $approve = $this->authority->institutionAllows($actor, PermissionCode::CurriculumApprove);
        abort_unless($edit || $approve || $this->authority->institutionAllows($actor, PermissionCode::ComplianceRead), 403);

        $versions = Curriculum::query()->whereNotNull('academic_pathway_id')
            ->with(['academicPathway.programme', 'academicPathway.specialization.department'])
            ->orderBy('academic_pathway_id')->orderByDesc('version')->get();
        $course = $this->course($courseId);
        $page = $coursePage ?? ($course === null ? 1 : $this->catalogue->pageFor($course->code, $courseFilters));
        $catalogue = $this->catalogue->read($page, $courseFilters);
        $version = $this->versionDetail->read($versionId);

        return [
            'structure' => $this->authority->institutionAllows($actor, PermissionCode::AcademicsManage),
            'courses' => $catalogue['rows'],
            'courseTotal' => $catalogue['total'],
            'coursePages' => [
                'previous' => $catalogue['previous'],
                'next' => $catalogue['next'],
                'current' => $catalogue['current'],
                'last' => $catalogue['last'],
                'from' => $catalogue['from'],
                'to' => $catalogue['to'],
            ],
            'course' => $course,
            'courseDefinition' => $course === null ? null
                : (collect($catalogue['rows'])->firstWhere('id', $course->id) ?? $this->catalogue->definition($course)),
            'courseRevision' => $this->revisionSelection->read($course, $revisionId),
            'courseFilters' => [
                'q' => $courseFilters['q'] ?? null,
                'level' => $courseFilters['level'] ?? null,
                'semester' => isset($courseFilters['semester']) ? (int) $courseFilters['semester'] : null,
                'requirement' => $courseFilters['requirement'] ?? null,
            ],
            'courseFilterOptions' => $this->catalogue->options(),
            'curricula' => $versions,
            'versionTotals' => $this->versionTotals($versions->modelKeys()),
            'versionDetail' => $version === null ? null : $version + [
                'totals' => $this->versionTotals([$version['version']->id])[$version['version']->id]
                    ?? ['units' => '0', 'levels' => []],
            ],
        ];
    }

    private function course(?string $id): ?Course
    {
        if ($id === null) {
            return null;
        }

        return Course::query()->findOrFail(strtolower($id), ['id', 'code']);
    }

    /**
     * Exact credit totals and the programme levels an assignment draws on, per version.
     *
     * @param  list<string>  $versionIds
     * @return array<string, array{units: string, levels: list<string>}>
     */
    private function versionTotals(array $versionIds): array
    {
        if ($versionIds === []) {
            return [];
        }

        $assignments = CurriculumCourse::query()
            ->join('programme_levels as levels', 'levels.id', '=', 'curriculum_courses.programme_level_id')
            ->whereIn('curriculum_courses.curriculum_id', $versionIds)
            ->orderBy('levels.position')->orderBy('levels.code')
            ->get(['curriculum_courses.curriculum_id', 'curriculum_courses.credits', 'levels.label']);

        return $assignments->groupBy('curriculum_id')
            ->map(fn (Collection $rows): array => [
                'units' => (string) $this->sumCredits($rows)->strippedOfTrailingZeros(),
                'levels' => $rows->pluck('label')->unique()->values()->all(),
            ])->all();
    }

    /** @param Collection<array-key, object> $rows */
    private function sumCredits(Collection $rows): BigDecimal
    {
        return $rows->reduce(
            fn (BigDecimal $total, object $row): BigDecimal => $total->plus((string) $row->credits),
            BigDecimal::zero(),
        );
    }
}
