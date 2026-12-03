<?php

namespace App\Enums\Learning;

/**
 * The kind of learning activity a weekly module runs. Nullable on the module: a module without a
 * type is ordinary reading and is not counted as an activity.
 */
enum LessonActivityType: string
{
    case Lecture = 'lecture';
    case Reading = 'reading';
    case Tutorial = 'tutorial';
    case Practical = 'practical';
    case Workshop = 'workshop';
    case Seminar = 'seminar';
}
