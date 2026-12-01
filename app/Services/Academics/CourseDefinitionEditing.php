<?php

namespace App\Services\Academics;

use App\Models\CurriculumCourse;
use App\Models\User;

final class CourseDefinitionEditing
{
    public function __construct(private CurriculumVersioning $versions) {}

    /**
     * The drawer edits the placement entry; the course code, title, outline and requirement
     * stay with the entry and are not part of the definition fields.
     *
     * @param  array{credits: string, description: string, level_id: string, semester_position: int}  $data
     */
    public function update(User $actor, CurriculumCourse $entry, array $data): void
    {
        $entry->loadMissing('course');

        $this->versions->change($entry->curriculum_id, 'entry', [
            'code' => $entry->course->code,
            'title' => $entry->title,
            'outline' => $entry->outline,
            'compulsory' => $entry->compulsory,
            ...$data,
        ], $actor);
    }
}
