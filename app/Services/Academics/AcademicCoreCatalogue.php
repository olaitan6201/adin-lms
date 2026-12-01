<?php

namespace App\Services\Academics;

use App\Models\Course;
use App\Models\CourseRevision;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One row per course identity for the catalogue table: the latest revision's title,
 * units and state, plus the level placement and prerequisites recorded on programme versions.
 */
final class AcademicCoreCatalogue
{
    /** @return list<array<string, mixed>> */
    public function read(): array
    {
        $courses = Course::query()->orderBy('code')->get(['id', 'code']);

        if ($courses->isEmpty()) {
            return [];
        }

        $ids = $courses->modelKeys();
        $revisions = $this->latestRevisions($ids);
        $placements = $this->placements($ids);
        $prerequisites = $this->prerequisites($ids);

        return $courses->map(function (Course $course) use ($revisions, $placements, $prerequisites): array {
            $revision = $revisions->get($course->id);
            $placement = $placements->get($course->id);

            return [
                'id' => $course->id,
                'name' => $course->code,
                'code' => $course->code,
                'title' => $revision?->title,
                'units' => $revision === null ? null : self::units($revision->standard_units),
                'level' => $placement?->label,
                'semester' => $placement === null ? null : (int) $placement->semester_position,
                'requirement' => $placement?->category,
                'prerequisite' => $prerequisites->get($course->id),
                'state' => $revision?->status?->value,
                'revision' => $revision?->id,
            ];
        })->all();
    }

    /**
     * @param  list<string>  $ids
     * @return Collection<string, CourseRevision>
     */
    private function latestRevisions(array $ids): Collection
    {
        return CourseRevision::query()
            ->whereIn('course_id', $ids)
            ->orderBy('course_id')
            ->orderBy('revision_number')
            ->get(['id', 'course_id', 'revision_number', 'title', 'standard_units', 'status'])
            ->groupBy('course_id')
            ->map(fn (Collection $rows): CourseRevision => $rows->last());
    }

    /**
     * The earliest programme-level placement recorded for each course; the catalogue shows
     * where a course first appears, not every version that assigns it.
     *
     * @param  list<string>  $ids
     * @return Collection<string, object>
     */
    private function placements(array $ids): Collection
    {
        return DB::table('curriculum_courses as entries')
            ->join('programme_levels as levels', 'levels.id', '=', 'entries.programme_level_id')
            ->whereIn('entries.course_id', $ids)
            ->orderBy('levels.position')
            ->orderBy('entries.semester_position')
            ->orderBy('entries.id')
            ->get(['entries.course_id', 'levels.label', 'entries.semester_position', 'entries.category'])
            ->groupBy('course_id')
            ->map(fn (Collection $rows): object => $rows->first());
    }

    /**
     * @param  list<string>  $ids
     * @return Collection<string, string>
     */
    private function prerequisites(array $ids): Collection
    {
        return DB::table('prerequisites as rules')
            ->join('curriculum_courses as entries', 'entries.id', '=', 'rules.curriculum_course_id')
            ->join('courses as required', 'required.id', '=', 'rules.required_course_id')
            ->whereIn('entries.course_id', $ids)
            ->orderBy('required.code')
            ->get(['entries.course_id', 'required.code'])
            ->groupBy('course_id')
            ->map(fn (Collection $rows): string => $rows->pluck('code')->unique()->implode(', '));
    }

    private static function units(string $value): string
    {
        return (string) BigDecimal::of($value)->strippedOfTrailingZeros();
    }
}
