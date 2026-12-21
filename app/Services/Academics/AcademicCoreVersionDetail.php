<?php

namespace App\Services\Academics;

use App\Models\Curriculum;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The complete read-only record behind the Curriculum versions drawer: the pathway
 * identity, approval evidence and every course assigned to the version.
 */
final class AcademicCoreVersionDetail
{
    /**
     * @return array{version: Curriculum, assignments: Collection<int, object>}|null
     */
    public function read(?string $versionId): ?array
    {
        if ($versionId === null) {
            return null;
        }

        $version = Curriculum::query()
            ->whereNotNull('academic_pathway_id')
            ->with([
                'academicPathway.programme',
                'academicPathway.specialization.department',
                'approvedBy',
            ])
            ->findOrFail($versionId);

        return [
            'version' => $version,
            'assignments' => $this->assignments($version),
        ];
    }

    /** @return Collection<int, object> */
    private function assignments(Curriculum $version): Collection
    {
        return DB::table('curriculum_courses as entries')
            ->join('courses', 'courses.id', '=', 'entries.course_id')
            ->leftJoin('programme_levels as levels', 'levels.id', '=', 'entries.programme_level_id')
            ->leftJoin('course_revisions as revisions', 'revisions.id', '=', 'entries.course_revision_id')
            ->where('entries.curriculum_id', $version->id)
            ->orderBy('levels.position')
            ->orderBy('entries.semester_position')
            ->orderBy('courses.code')
            ->get([
                'courses.id as course_id',
                'courses.code',
                'entries.title',
                'entries.credits',
                'entries.category',
                'entries.semester_position',
                'levels.label as level_label',
                'revisions.title as revision_title',
                'revisions.id as revision_id',
                'revisions.revision_number',
            ]);
    }
}
