<?php

namespace App\Services\Admin;

use App\Models\AllocationRequest;
use App\Services\Lookups\OfferingLabels;

/**
 * The allocation requests lecturers filed, newest first, for the academic office to read on the
 * delivery desk. The row carries the lecturer, the course asked for and the note they left.
 */
final class AllocationRequestQueue
{
    /** @return list<array<string, mixed>> */
    public function latest(): array
    {
        return AllocationRequest::query()
            ->with([
                'lecturer.user:id,full_name',
                'offering.curriculumCourse.course:id,code',
                'offering.curriculumCourse:id,title,course_id',
                'offering.semester.session:id,label',
                'offering.semester:id,session_id,position',
            ])
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn (AllocationRequest $request): array => [
                'id' => $request->id,
                'lecturer' => $request->lecturer?->user?->full_name ?? 'Unknown lecturer',
                'course' => $request->offering === null ? 'Offering removed' : OfferingLabels::label($request->offering),
                'context' => $request->offering === null ? null : OfferingLabels::description($request->offering),
                'note' => $request->note,
                'requested' => $request->created_at?->diffForHumans() ?? '',
            ])
            ->all();
    }
}
