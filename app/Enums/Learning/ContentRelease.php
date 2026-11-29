<?php

namespace App\Enums\Learning;

/**
 * Release state of a content record on the admin library desk. A lesson is never Restricted and a
 * material is never a Draft, because only lessons carry an authoring kind.
 */
enum ContentRelease: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Restricted = 'restricted';
}
