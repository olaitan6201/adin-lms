<?php

namespace App\Services\Lecturer;

use App\Enums\Learning\ContentRelease;
use App\Models\Offering;
use App\Services\Admin\ContentLessonRows;
use App\Services\Admin\ContentResourceRows;

/**
 * Weekly modules and resources for the lecturer workspace, with the lecturer's own authoring links
 * so the page cannot offer a destination this role does not own.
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
        $routes = ['update' => 'lecturer.courses.lessons.save', 'materials' => 'lecturer.courses.materials.store'];

        return array_map(fn (array $row): array => [
            'id' => $row['id'],
            'order' => $row['order'],
            'title' => $row['title'],
            'kind' => $row['kind'],
            'activity' => $row['activity'],
            'opensAt' => $row['opensAt'],
            'closesAt' => $row['closesAt'],
            'items' => $row['items'],
            'completion' => $row['completion'],
            'state' => $row['state'],
            'stateLabel' => $this->label(ContentRelease::from($row['state'])),
            'published' => $row['published'],
            'edit' => route('lecturer.courses.lessons.show', ['offering' => $offering->id, 'lesson' => $row['id']], absolute: false),
            'update' => $row['update'],
            'materials' => $row['materials'],
        ], $this->lessons->rows($offering, $routes));
    }

    /** @return list<array<string, mixed>> */
    public function resources(Offering $offering): array
    {
        $routes = [
            'detail' => 'lecturer.courses.resources.show',
            'download' => 'learning.download',
            'update' => 'lecturer.courses.materials.access',
        ];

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
            'detail' => $row['detail'],
        ], $this->resources->rows($offering, $routes));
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
