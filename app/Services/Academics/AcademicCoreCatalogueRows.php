<?php

namespace App\Services\Academics;

use App\Models\Course;
use App\Models\CourseRevision;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * One row per course, defined by the curriculum entry that places it (title, units, level,
 * semester, requirement and prerequisite) or by the revision that supplies its content.
 */
final class AcademicCoreCatalogueRows
{
    public function __construct(private readonly AcademicCoreCatalogueReads $reads) {}

    /**
     * @param  Collection<int, Course>  $courses
     * @return list<array<string, mixed>>
     */
    public function for(Collection $courses): array
    {
        if ($courses->isEmpty()) {
            return [];
        }

        $ids = $courses->modelKeys();
        $placements = $this->reads->placements($ids);
        $entryIds = $placements->pluck('id')->all();
        $revisions = $this->reads->revisions($placements);
        $latest = $this->reads->latestRevisions($ids);
        $levels = $this->reads->levels($placements);
        $prerequisites = $this->reads->prerequisites($entryIds);
        $outcomes = $this->reads->outcomes($entryIds);

        $rows = $courses->map(function (Course $course) use ($placements, $revisions, $latest, $levels, $prerequisites, $outcomes): array {
            $placement = $placements->get($course->id);
            $revision = $this->revisionFor($placement, $revisions, $latest->get($course->id));

            return [
                'id' => $course->id,
                'code' => $course->code,
                'title' => $placement?->title ?? $revision?->title,
                'units' => self::units($revision?->standard_units ?? $placement?->credits),
                'level' => $levels->get($placement?->programme_level_id ?? $placement?->level_id),
                'semester' => $placement?->semester_position,
                'requirement' => $placement?->category ?? ($placement?->compulsory === null ? null : ($placement->compulsory ? 'core' : 'elective')),
                'prerequisite' => $placement?->id === null ? null : $prerequisites->get($placement->id),
                'state' => $revision?->status?->value ?? $placement?->version_status,
                'description' => $placement?->description ?? $revision?->description,
                'learning_outcomes' => $placement?->id === null
                    ? self::lines($revision?->learning_outcomes)
                    : ($outcomes->get($placement->id) ?? self::lines($revision?->learning_outcomes)),
            ];
        })->all();

        return $this->withPrerequisiteNames($rows);
    }

    private function revisionFor(?object $placement, Collection $revisions, ?CourseRevision $latest): ?CourseRevision
    {
        if ($placement === null) {
            return $latest;
        }

        return $placement->course_revision_id === null ? null : $revisions->get($placement->course_revision_id);
    }

    /**
     * The drawer lists prerequisites by code and title; the table lists the codes alone.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withPrerequisiteNames(array $rows): array
    {
        $titles = collect($rows)->pluck('title', 'code');

        return array_map(function (array $row) use ($titles): array {
            $codes = $row['prerequisite'] === null ? [] : explode(', ', $row['prerequisite']);
            $row['prerequisite_names'] = array_map(
                fn (string $code): string => trim($code.' '.($titles->get($code) ?? '')),
                $codes,
            );

            return $row;
        }, $rows);
    }

    /** @return list<string> */
    private static function lines(?string $value): array
    {
        return collect(explode("\n", (string) $value))
            ->map(fn (string $line): string => trim($line))
            ->filter()
            ->values()
            ->all();
    }

    private static function units(string|int|float|null $value): ?string
    {
        return $value === null ? null : (string) BigDecimal::of((string) $value)->strippedOfTrailingZeros();
    }
}
