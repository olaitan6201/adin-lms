<?php

namespace App\Services\Portal;

/**
 * What this hydration run has already worked out, so a record is read and written once.
 *
 * Two facts are kept per record: the identifier the feed uses for it from now on, and the values the feed
 * wrote there. The first is what makes a replay land on the row the last load placed, and what lets a preview
 * hang children off a record it deliberately never inserted. The second lets a later pass repeat what an
 * earlier one derived — a curriculum placement takes its title from the course the catalogue pass read —
 * without a dry run having to query rows it did not write. A record whose parents the feed reported it would
 * move is additionally marked with those columns, which is how a writer knows a child of it would be checked
 * against a shape the portal never published.
 */
final class PortalPlacedRecords
{
    /**
     * @var array<string, array{id: string, attributes: array<string, mixed>}>
     */
    private array $records = [];

    /**
     * @var array<string, list<string>>
     */
    private array $disputed = [];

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

    /**
     * Mark the parents the feed reported it would move but left alone, so a writer can tell which of this
     * record's places in the hierarchy are not the shape the portal published.
     *
     * @param  list<string>  $fields
     */
    public function dispute(string $slot, array $fields): void
    {
        $this->disputed[$slot] = array_values(array_unique([...($this->disputed[$slot] ?? []), ...$fields]));
    }

    public function holdsField(string $slot, string $field): bool
    {
        return in_array($field, $this->disputed[$slot] ?? [], true);
    }

    /**
     * What has been worked out so far, in the shape only this class reads.
     *
     * @return array{records: array<string, array{id: string, attributes: array<string, mixed>}>, disputed: array<string, list<string>>}
     */
    public function standing(): array
    {
        return ['records' => $this->records, 'disputed' => $this->disputed];
    }

    /**
     * Stand where the run stood before an attempt the database rolled back. A record that attempt resolved is
     * gone from the registers with it, so its identifier cannot be carried into the retry; a record an earlier
     * batch placed stands, and this is the standing taken after that batch, so its identifier is kept.
     *
     * @param  array{records: array<string, array{id: string, attributes: array<string, mixed>}>, disputed: array<string, list<string>>}  $standing
     */
    public function return_to(array $standing): void
    {
        $this->records = $standing['records'];
        $this->disputed = $standing['disputed'];
    }
}
