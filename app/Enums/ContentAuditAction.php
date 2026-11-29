<?php

namespace App\Enums;

/**
 * Audit outcomes for institution content library changes made from the admin desk.
 */
enum ContentAuditAction: string
{
    case LessonSaved = 'content.lesson.saved';
    case MaterialRevised = 'content.material.revised';
    case AccessUpdated = 'content.material.access';
}
