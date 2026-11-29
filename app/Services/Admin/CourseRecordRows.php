<?php

namespace App\Services\Admin;

use App\Models\Course;
use App\Models\CourseOutcome;
use App\Models\CurriculumCourse;
use App\Models\OutcomeMapping;
use App\Models\Prerequisite;
use App\Models\ProgrammeOutcome;
use App\Services\Assessment\DeskPoints;
use Illuminate\Database\Eloquent\Collection;

/**
 * One course's catalogue record: the curriculum listing an operator is reading, the outcomes it
 * carries, the programme outcomes they map to and the prerequisite courses recorded against it.
 */
final class CourseRecordRows
{
    /**
     * Curriculum listings for the course, newest curriculum version first.
     *
     * @return Collection<int, CurriculumCourse>
     */
    public function listings(Course $course): Collection
    {
        return CurriculumCourse::query()
            ->join('curricula', 'curricula.id', '=', 'curriculum_courses.curriculum_id')
            ->where('curriculum_courses.course_id', $course->id)
            ->orderByDesc('curricula.version')
            ->orderByDesc('curriculum_courses.created_at')
            ->orderBy('curriculum_courses.id')
            ->with(['curriculum.programme:id,name,code', 'level:id,label'])
            ->get([
                'curriculum_courses.id',
                'curriculum_courses.curriculum_id',
                'curriculum_courses.course_id',
                'curriculum_courses.title',
                'curriculum_courses.description',
                'curriculum_courses.outline',
                'curriculum_courses.credits',
                'curriculum_courses.level_id',
                'curriculum_courses.semester_position',
                'curriculum_courses.compulsory',
                'curriculum_courses.category',
                'curriculum_courses.requirement_mode',
            ]);
    }

    /**
     * @param  Collection<int, CurriculumCourse>  $listings
     * @param  list<array<string, mixed>>  $offerings
     * @return array<string, mixed>
     */
    public function record(Course $course, Collection $listings, array $offerings): array
    {
        $listing = $listings->first();

        return [
            'id' => $course->id,
            'code' => $course->code,
            'department' => $course->department?->name,
            'listedAt' => $course->created_at?->toDateString(),
            'listings' => $listings->count(),
            'definition' => $listing === null ? null : $this->definition($listing),
            'outcomes' => $listing === null ? [] : $this->outcomes($listing),
            'prerequisites' => $listing === null ? [] : $this->prerequisites($listing),
            'offerings' => $offerings,
        ];
    }

    /** @return array<string, mixed> */
    private function definition(CurriculumCourse $listing): array
    {
        $curriculum = $listing->curriculum;

        return [
            'id' => $listing->id,
            'title' => $listing->title,
            'purpose' => $listing->description,
            'outline' => $listing->outline,
            'credits' => DeskPoints::show((string) $listing->credits),
            'level' => $listing->level?->label,
            'semesterPosition' => (int) $listing->semester_position,
            'compulsory' => (bool) $listing->compulsory,
            'category' => $listing->pathwayCategory?->value,
            'requirementMode' => $listing->pathwayRequirementMode?->value,
            'programme' => $curriculum?->programme?->name,
            'version' => $curriculum?->version,
            'state' => $curriculum?->status?->value,
            'approvedAt' => $curriculum?->approved_at?->toDateString(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function outcomes(CurriculumCourse $listing): array
    {
        $outcomes = CourseOutcome::query()
            ->where('curriculum_course_id', $listing->id)
            ->orderBy('id')
            ->get(['id', 'statement']);
        $mapped = $this->programmeStatements($outcomes->modelKeys());

        return $outcomes
            ->map(fn (CourseOutcome $outcome): array => [
                'id' => $outcome->id,
                'statement' => $outcome->statement,
                'mapped' => $mapped[$outcome->id] ?? [],
            ])
            ->all();
    }

    /**
     * @param  list<string>  $outcomeIds
     * @return array<string, list<string>>
     */
    private function programmeStatements(array $outcomeIds): array
    {
        if ($outcomeIds === []) {
            return [];
        }

        $mappings = OutcomeMapping::query()
            ->whereIn('course_outcome_id', $outcomeIds)
            ->orderBy('id')
            ->get(['course_outcome_id', 'programme_outcome_id']);
        $statements = ProgrammeOutcome::query()
            ->whereIn('id', $mappings->pluck('programme_outcome_id')->unique()->all())
            ->orderBy('id')
            ->pluck('statement', 'id');

        return $mappings
            ->filter(fn (OutcomeMapping $mapping): bool => $statements->has($mapping->programme_outcome_id))
            ->groupBy('course_outcome_id')
            ->map(fn (Collection $rows): array => $rows
                ->map(fn (OutcomeMapping $row): string => (string) $statements[$row->programme_outcome_id])
                ->all())
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function prerequisites(CurriculumCourse $listing): array
    {
        return Prerequisite::query()
            ->where('curriculum_course_id', $listing->id)
            ->with('requiredCourse.curriculumCourses:id,course_id,title')
            ->orderBy('id')
            ->get(['id', 'required_course_id'])
            ->map(fn (Prerequisite $row): array => [
                'id' => $row->id,
                'code' => $row->requiredCourse?->code,
                'title' => $row->requiredCourse?->curriculumCourses->first()?->title,
            ])
            ->all();
    }
}
