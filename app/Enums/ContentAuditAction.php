<?php

namespace App\Enums;

/**
 * Audit outcomes for content library changes.
 */
enum ContentAuditAction: string
{
    case LessonSaved = 'content.lesson.saved';
    case MaterialRevised = 'content.material.revised';
    case MaterialRestored = 'content.material.restored';
    case AccessUpdated = 'content.material.access';
}
