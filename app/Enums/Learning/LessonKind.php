<?php

namespace App\Enums\Learning;

use Illuminate\Support\Str;

enum LessonKind: string
{
    public const DRAFT_PREFIX = 'draft:';

    case Chapter = 'chapter';
    case Overview = 'overview';
    case Topic = 'topic';
    case Weekly = 'weekly';

    public function stored(bool $published): string
    {
        return $published ? $this->value : self::DRAFT_PREFIX.$this->value;
    }

    /**
     * Whether a stored value is unpublished. Publishing is carried inside the kind rather than in its own
     * column, so every reader that asks what a lesson is has to know how the draft is written.
     */
    public static function isDraft(?string $stored): bool
    {
        return str_starts_with((string) $stored, self::DRAFT_PREFIX);
    }

    /**
     * The kind an author chose, with the storage-only draft prefix removed. The strip is anchored, so a
     * stored value carrying the prefix twice is not read back as a publishable kind.
     */
    public static function authored(?string $stored): string
    {
        $value = (string) $stored;

        return self::isDraft($value) ? Str::after($value, self::DRAFT_PREFIX) : $value;
    }
}
