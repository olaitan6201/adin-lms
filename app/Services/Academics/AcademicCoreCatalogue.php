<?php

namespace App\Services\Academics;

use App\Models\Course;
use App\Models\CourseRevision;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One row per course, defined by the curriculum entry that places it (title, units, level,
 * semester, requirement and prerequisite) or by the revision that supplies its content.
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
        $placements = $this->placements($ids);
        $entryIds = $placements->pluck('id')->all();
        $revisions = $this->revisions($placements);
        $latest = $this->latestRevisions($ids);
        $levels = $this->levels($placements);
        $prerequisites = $this->prerequisites($entryIds);
        $outcomes = $this->outcomes($entryIds);

        $rows = $courses->map(function (Course $course) use ($placements, $revisions, $latest, $levels, $prerequisites, $outcomes): array {
            $placement = $placements->get($course->id);
            $revision = $this->revisionFor($placement, $revisions, $latest->get($course->id));
            $levelId = $placement?->level_id;
            $compulsory = $placement?->compulsory;

            return [
                'id' => $course->id,
                'name' => $course->code,
                'code' => $course->code,
                'entry_id' => $placement?->id,
                'curriculum_id' => $placement?->version_id,
                'title' => $placement?->title ?? $revision?->title,
                'units' => self::units($revision?->standard_units ?? $placement?->credits),
                'level' => $levels->get($placement?->programme_level_id ?? $levelId),
                'level_id' => $levelId,
                'semester' => $placement?->semester_position,
                'requirement' => $placement?->category ?? ($compulsory === null ? null : ($compulsory ? 'core' : 'elective')),
                'prerequisite' => $placement?->id === null ? null : $prerequisites->get($placement->id),
                'state' => $revision?->status?->value ?? $placement?->version_status,
                'description' => $placement?->description ?? $revision?->description,
                'learning_outcomes' => $placement?->id === null
                    ? self::lines($revision?->learning_outcomes)
                    : ($outcomes->get($placement->id) ?? self::lines($revision?->learning_outcomes)),
                'editable' => $placement !== null
                    && $levelId !== null
                    && $placement->version_status === 'draft'
                    && $placement->version_pathway_id === null,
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

    /** The entry from the newest curriculum version that places each course. */
    private function placements(array $ids): Collection
    {
        return DB::table('curriculum_courses as entries')
            ->join('curricula as versions', 'versions.id', '=', 'entries.curriculum_id')
            ->whereIn('entries.course_id', $ids)
            ->orderBy('versions.version')
            ->orderBy('entries.id')
            ->get([
                'entries.id', 'entries.course_id', 'entries.course_revision_id', 'entries.title',
                'entries.description', 'entries.credits', 'entries.level_id', 'entries.programme_level_id',
                'entries.semester_position', 'entries.category', 'entries.compulsory',
                'versions.id as version_id', 'versions.status as version_status',
                'versions.academic_pathway_id as version_pathway_id',
            ])
            ->groupBy('course_id')
            ->map(fn (Collection $rows): object => $rows->last());
    }

    private function revisions(Collection $placements): Collection
    {
        $ids = $placements->pluck('course_revision_id')->filter()->unique()->values()->all();

        if ($ids === []) {
            return collect();
        }

        return CourseRevision::query()
            ->whereIn('id', $ids)
            ->get(['id', 'title', 'description', 'learning_outcomes', 'standard_units', 'status'])
            ->keyBy('id');
    }

    private function latestRevisions(array $ids): Collection
    {
        return CourseRevision::query()
            ->whereIn('course_id', $ids)
            ->orderBy('course_id')
            ->orderBy('revision_number')
            ->get(['id', 'course_id', 'revision_number', 'title', 'description', 'learning_outcomes', 'standard_units', 'status'])
            ->groupBy('course_id')
            ->map(fn (Collection $rows): CourseRevision => $rows->last());
    }

    private function levels(Collection $placements): Collection
    {
        $academic = $placements->pluck('level_id')->filter()->unique()->values()->all();
        $programme = $placements->pluck('programme_level_id')->filter()->unique()->values()->all();
        $labels = DB::table('academic_levels')->whereIn('id', $academic)->pluck('label', 'id')->all();

        foreach (DB::table('programme_levels')->whereIn('id', $programme)->pluck('label', 'id') as $id => $label) {
            $labels[$id] = $label;
        }

        return collect($labels);
    }

    private function prerequisites(array $entryIds): Collection
    {
        if ($entryIds === []) {
            return collect();
        }

        return DB::table('prerequisites as rules')
            ->join('courses as required', 'required.id', '=', 'rules.required_course_id')
            ->whereIn('rules.curriculum_course_id', $entryIds)
            ->orderBy('required.code')
            ->get(['rules.curriculum_course_id', 'required.code'])
            ->groupBy('curriculum_course_id')
            ->map(fn (Collection $rows): string => $rows->pluck('code')->unique()->implode(', '));
    }

    private function outcomes(array $entryIds): Collection
    {
        if ($entryIds === []) {
            return collect();
        }

        return DB::table('course_outcomes')
            ->whereIn('curriculum_course_id', $entryIds)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['curriculum_course_id', 'statement'])
            ->groupBy('curriculum_course_id')
            ->map(fn (Collection $rows): array => $rows->pluck('statement')->values()->all());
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
                fn (string $code): string => trim("$code {$titles[$code]}"),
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
