<?php

namespace Tests\Feature\Student;

use Tests\Support\BuildsCoursePlayer;

/** The frozen shape the learner's course player promises, shared by the access and the reading tests. */
abstract class StudentCoursePlayerCase extends StudentOverviewCase
{
    use BuildsCoursePlayer;

    protected const PROPS = ['base', 'title', 'lessons', 'player'];

    protected const DESK_ONLY = ['staff', 'preview', 'canTeach', 'startOverview', 'quizzes', 'lessonKinds'];

    protected const PLAYER = ['header', 'meters', 'questionHref', 'integrationHref', 'resources', 'activities',
        'outcomes', 'currentId', 'previous', 'next', 'updatedLabel', 'offlineHref'];

    protected const HEADER = ['code', 'mode', 'lecturer', 'progress'];

    protected const METER = ['label', 'value', 'caption'];

    protected const RESOURCE = ['id', 'name', 'typeLabel', 'sizeLabel', 'downloadHref'];

    protected const ACTIVITY = ['id', 'title', 'kindLabel', 'detailLabel', 'href'];

    protected const STEP = ['id', 'position', 'title'];

    protected const LESSON = ['id', 'position', 'title', 'duration_minutes', 'opens_at', 'closes_at', 'body',
        'locked', 'prerequisite_id', 'published', 'kind', 'completed_at', 'materials'];
}
