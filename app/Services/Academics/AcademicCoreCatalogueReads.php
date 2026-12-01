<?php

namespace App\Services\Academics;

use App\Models\CourseRevision;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The supporting records a catalogue row is built from: the curriculum entry that places a
 * course, the revision it cites, the newest revision, level labels, prerequisite codes and
 * learning outcomes. Shared by the paged workspace and the full catalogue export.
 */
final class AcademicCoreCatalogueReads
{
    /** The entry from the newest curriculum version that places each course. */
    public function placements(array $ids): Collection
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
                'versions.status as version_status',
            ])
            ->groupBy('course_id')
            ->map(fn (Collection $rows): object => $rows->last());
    }

    public function revisions(Collection $placements): Collection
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

    public function latestRevisions(array $ids): Collection
    {
        return CourseRevision::query()
            ->whereIn('course_id', $ids)
            ->orderBy('course_id')
            ->orderBy('revision_number')
            ->get(['id', 'course_id', 'revision_number', 'title', 'description', 'learning_outcomes', 'standard_units', 'status'])
            ->groupBy('course_id')
            ->map(fn (Collection $rows): CourseRevision => $rows->last());
    }

    public function levels(Collection $placements): Collection
    {
        $academic = $placements->pluck('level_id')->filter()->unique()->values()->all();
        $programme = $placements->pluck('programme_level_id')->filter()->unique()->values()->all();
        $labels = DB::table('academic_levels')->whereIn('id', $academic)->pluck('label', 'id')->all();

        foreach (DB::table('programme_levels')->whereIn('id', $programme)->pluck('label', 'id') as $id => $label) {
            $labels[$id] = $label;
        }

        return collect($labels);
    }

    public function prerequisites(array $entryIds): Collection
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

    public function outcomes(array $entryIds): Collection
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
}
