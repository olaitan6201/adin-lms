<?php

namespace App\Enums\Assessment;

/**
 * Audit outcome for the institution grade scale: the stored A–F boundary change.
 */
enum GradeScaleAction: string
{
    case Saved = 'assessment.grade_scale.saved';
}
