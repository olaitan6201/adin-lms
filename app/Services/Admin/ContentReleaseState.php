<?php

namespace App\Services\Admin;

use App\Enums\Learning\ContentRelease;
use App\Enums\Learning\LessonKind;
use App\Models\LearningMaterial;
use App\Models\Module;
use App\Policies\LearningPolicy;

/**
 * Resolves the release state shown for a lesson or a resource from the same rules the learner
 * surfaces use, so the library desk never invents a second definition of availability.
 */
final class ContentReleaseState
{
    public function __construct(private LearningPolicy $policy) {}

    public function for(Module|LearningMaterial $record): ContentRelease
    {
        if ($record instanceof LearningMaterial && $record->restrictions) {
            return ContentRelease::Restricted;
        }

        if ($record instanceof Module && $this->draft($record)) {
            return ContentRelease::Draft;
        }

        return $this->policy->released($record) ? ContentRelease::Published : ContentRelease::Scheduled;
    }

    public function draft(Module $lesson): bool
    {
        return str_starts_with((string) $lesson->kind, LessonKind::DRAFT_PREFIX);
    }

    /** The authored kind without the draft prefix used only for storage. */
    public function kind(Module $lesson): string
    {
        return str((string) $lesson->kind)->after(LessonKind::DRAFT_PREFIX)->toString();
    }
}
