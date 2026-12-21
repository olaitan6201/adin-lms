<?php

namespace App\Services\Academics;

use App\Models\Course;
use App\Models\CourseRevision;

class CourseRevisionSelection
{
    public function read(?Course $course, ?string $revisionId): ?CourseRevision
    {
        if ($course === null) {
            return null;
        }
        $query = CourseRevision::where('course_id', $course->id)->with('approvedBy');

        return $revisionId === null
            ? $query->orderByDesc('revision_number')->first()
            : $query->findOrFail(strtolower($revisionId));
    }
}
