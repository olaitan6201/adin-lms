<?php

namespace App\Services\Admin;

use App\Models\Offering;
use App\Services\Lookups\LikeSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The delivery register query: the offering rows the desk lists, narrowed by the facets the filter row
 * sends. The paged table, the pipeline counts and the CSV export all read through here, so a download
 * and the screen it came from cannot disagree about which offerings match.
 */
final class DeliveryRegisterQuery
{
    /** The query keys that narrow the register, in the order the filter row shows them. */
    public const FACETS = ['state', 'q', 'term', 'section', 'mode', 'lead'];

    /**
     * The register in table order, with the records a row is decorated from already loaded.
     *
     * @param  array<string, string>  $filters
     */
    public function offerings(array $filters): Builder
    {
        return $this->filtered($filters)
            ->with([
                'curriculumCourse:id,title,course_id,course_revision_id',
                'curriculumCourse.course:id,code',
                'curriculumCourse.courseRevision:id,title',
                'semester:id,position,session_id',
                'semester.session:id,label',
                'approvedBy:id,full_name',
            ])
            ->orderBy('external_offering_id')
            ->orderBy('id');
    }

    /**
     * How many offerings each lifecycle state holds under these facets. The state itself is left out,
     * because the cards are the control that chooses it: narrowing to one would blank the other three.
     *
     * @param  array<string, string>  $filters
     * @return Collection<string, int>
     */
    public function statusCounts(array $filters): Collection
    {
        return $this->filtered(array_diff_key($filters, array_flip(['state'])))
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<Offering>
     */
    private function filtered(array $filters): Builder
    {
        $query = Offering::query();

        foreach (['state' => 'status', 'term' => 'semester_id', 'section' => 'section',
            'mode' => 'delivery_mode', 'lead' => 'lead_lecturer_id'] as $facet => $column) {
            if (isset($filters[$facet])) {
                $query->where($column, $filters[$facet]);
            }
        }

        $this->whereReference($query, $filters['q'] ?? null);

        return $query;
    }

    /** One phrase may be answered by the upstream reference or by the curriculum entry behind it. */
    private function whereReference(Builder $query, ?string $term): void
    {
        if ($term === null || trim($term) === '') {
            return;
        }

        $query->where(function (Builder $match) use ($term): void {
            LikeSearch::contains($match, 'offerings.external_offering_id', $term);
            $match->orWhereHas('curriculumCourse', function (Builder $entry) use ($term): void {
                LikeSearch::contains($entry, 'curriculum_courses.title', $term);
                $entry->orWhereHas('courseRevision', fn (Builder $revision) => LikeSearch::contains($revision, 'course_revisions.title', $term));
                $entry->orWhereHas('course', fn (Builder $course) => LikeSearch::contains($course, 'courses.code', $term));
            });
        });
    }
}
