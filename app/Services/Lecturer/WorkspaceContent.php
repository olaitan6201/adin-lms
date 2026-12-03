<?php

namespace App\Services\Lecturer;

use App\Enums\Learning\ContentRelease;
use App\Models\Offering;
use App\Services\Admin\ContentLessonRows;
use App\Services\Admin\ContentResourceRows;

/**
 * Weekly modules and resources for the lecturer workspace. The admin editor links are dropped so
 * the page cannot offer a destination this role does not own.
 */
final class WorkspaceContent
{
    public function __construct(
        private readonly ContentLessonRows $lessons,
        private readonly ContentResourceRows $resources,
    ) {}

    /** @return list<array<string, mixed>> */
    public function lessons(Offering $offering): array
    {
        return array_map(fn (array $row): array => [
            'id' => $row['id'],
            'order' => $row['order'],
            'title' => $row['title'],
            'items' => $row['items'],
            'completion' => $row['completion'],
            'state' => $row['state'],
            'stateLabel' => $this->label(ContentRelease::from($row['state'])),
            'published' => $row['published'],
        ], $this->lessons->rows($offering));
    }

    /** @return list<array<string, mixed>> */
    public function resources(Offering $offering): array
    {
        return array_map(fn (array $row): array => [
            'id' => $row['id'],
            'title' => $row['title'],
            'lesson' => $row['lesson'],
            'type' => $row['type'],
            'size' => $row['size'],
            'version' => $row['version'],
            'updated' => $row['updated'],
            'state' => $row['state'],
            'stateLabel' => $this->label(ContentRelease::from($row['state'])),
        ], $this->resources->rows($offering));
    }

    private function label(ContentRelease $state): string
    {
        return match ($state) {
            ContentRelease::Draft => 'Draft',
            ContentRelease::Scheduled => 'Scheduled',
            ContentRelease::Published => 'Published',
            ContentRelease::Restricted => 'Restricted',
        };
    }
}
