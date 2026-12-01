<?php

namespace App\Services\Academics;

use App\Enums\PermissionCode;
use App\Enums\StructureRegisterStatus;
use App\Models\AcademicLevel;
use App\Models\AcademicPathway;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Department;
use App\Models\EntryCohort;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

final class AcademicCorePage
{
    public function __construct(
        private ScopedAuthority $authority,
        private AcademicCoreCurriculumView $curricula,
        private AcademicCoreCatalogue $catalogue,
    ) {}

    public function read(User $actor, ?string $courseId, ?string $curriculumId): array
    {
        $edit = $this->authority->institutionAllows($actor, PermissionCode::CurriculumEdit);
        $approve = $this->authority->institutionAllows($actor, PermissionCode::CurriculumApprove);
        abort_unless($edit || $approve || $this->authority->institutionAllows($actor, PermissionCode::ComplianceRead), 403);

        $versions = Curriculum::query()->whereNotNull('academic_pathway_id')
            ->with(['academicPathway.programme', 'academicPathway.specialization.department'])
            ->orderBy('academic_pathway_id')->orderByDesc('version')->get();

        return [
            'edit' => $edit,
            'approve' => $approve,
            'structure' => $this->authority->institutionAllows($actor, PermissionCode::AcademicsManage),
            'departments' => Department::query()->orderBy('name')->orderBy('code')->get(['id', 'name', 'code']),
            'levels' => AcademicLevel::query()->orderBy('label')->get(['id', 'label']),
            'courses' => $this->catalogue->read(),
            'pathways' => AcademicPathway::query()
                ->where('status', StructureRegisterStatus::Active)
                ->with(['programme:id,name,code', 'specialization:id,department_id,name,code', 'specialization.department:id,code'])
                ->orderBy('id')->get(),
            'sessions' => AcademicSession::query()->orderByDesc('starts_on')->orderBy('id')->get(['id', 'label']),
            'cohorts' => EntryCohort::query()->orderBy('code')->orderBy('id')->get(['id', 'code', 'label']),
            'course' => $this->course($courseId),
            'curricula' => $versions,
            'versionTotals' => $this->versionTotals($versions->modelKeys()),
            'curriculum' => $this->curricula->read($curriculumId),
        ];
    }

    private function course(?string $id): ?array
    {
        if ($id === null) {
            return null;
        }

        $course = Course::query()->findOrFail(strtolower($id), ['id', 'code']);

        return [
            'course' => $course,
            'revisions' => CourseRevision::query()->where('course_id', $course->id)
                ->orderByDesc('revision_number')->get([
                    'id', 'title', 'description', 'syllabus', 'learning_outcomes', 'standard_units', 'revision_number', 'status',
                ]),
        ];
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
