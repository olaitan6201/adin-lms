<?php

namespace App\Services\Portal;

/**
 * What this hydration run has already worked out, so a record is read and written once.
 *
 * Two facts are kept per record: the identifier the feed uses for it from now on, and the values the feed
 * wrote there. The first is what makes a replay land on the row the last load placed, and what lets a preview
 * hang children off a record it deliberately never inserted. The second lets a later pass repeat what an
 * earlier one derived — a curriculum placement takes its title from the course the catalogue pass read —
 * without a dry run having to query rows it did not write.
 */
final class PortalPlacedRecords
{
    /**
     * @var array<string, array{id: string, attributes: array<string, mixed>}>
     */
    private array $records = [];

    public function holds(string $slot): bool
    {
        return array_key_exists($slot, $this->records);
    }

    public function id(string $slot): ?string
    {
        return $this->records[$slot]['id'] ?? null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function remember(string $slot, string $id, array $attributes): string
    {
        $this->records[$slot] = ['id' => $id, 'attributes' => $attributes];

        return $id;
    }

    /**
     * The values the feed intends this record to hold, which is what it published rather than what an
     * earlier load wrote: a parent the portal would move is reported, not copied out of the row.
     *
     * @return array<string, mixed>
     */
    public function attributes(string $slot): array
    {
        return $this->records[$slot]['attributes'] ?? [];
    }
}
