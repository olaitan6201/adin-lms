<?php

namespace App\Services\Portal;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One hydration run: the record-level rules every portal writer shares.
 *
 * A portal row is placed against the natural key its target already uses rather than a surrogate this
 * application invented, so the next replay finds the row the last one wrote and the demo registers keep
 * their own codes alongside it. The feed may correct a description it owns; it never moves a record to a
 * different parent, because parentage is a decision a person makes on a desk, not news a feed brings.
 *
 * A dry run resolves every row the same way and reports the same counters, which is what makes the preview
 * worth reading before a real load. Nothing is written, so a record that does not exist yet is carried
 * forward as a placeholder its own children hang off. Counting and the audit trail belong to
 * {@see PortalHydrationLedger}, and the records resolved so far to {@see PortalPlacedRecords}.
 */
final class PortalHydrationRun
{
    private PortalHydrationLedger $ledger;

    private PortalPlacedRecords $placed;

    public function __construct(
        private readonly bool $writes,
        ?string $actorId = null,
    ) {
        $this->ledger = new PortalHydrationLedger($writes, $actorId);
        $this->placed = new PortalPlacedRecords;
    }

    /**
     * Place one record and return the identifier the feed uses for it from here on.
     *
     * @param  array<string, mixed>  $key  the target's natural key columns
     * @param  array<string, mixed>  $attributes  the columns the feed owns and may change
     * @param  list<string>  $parents  attributes naming a place in the hierarchy, which the feed never moves
     */
    public function place(string $view, string $table, array $key, array $attributes = [], array $parents = []): ?string
    {
        $slot = PortalHydrationValues::slot($table, $key);
        if ($this->placed->holds($slot)) {
            return $this->placed->id($slot);
        }

        $existing = DB::table($table)->where($key)->first();
        if ($existing === null) {
            return $this->insert($slot, $table, $key, $attributes);
        }

        return $this->reconcile($view, $slot, $table, $key, $attributes, $parents, (array) $existing);
    }

    /**
     * The record a portal reference names, whether the feed or an officer placed it.
     *
     * @param  array<string, mixed>  $key
     */
    public function id(string $table, array $key): ?string
    {
        $slot = PortalHydrationValues::slot($table, $key);
        if ($this->placed->holds($slot)) {
            return $this->placed->id($slot);
        }

        $stored = DB::table($table)->where($key)->value('id');

        return $stored === null ? null : $this->placed->remember($slot, (string) $stored, []);
    }

    /**
     * The values this run published for a record it has already placed, which is how the curriculum pass
     * repeats the title the catalogue pass read without asking the portal for the course a second time.
     *
     * @param  array<string, mixed>  $key
     * @return array<string, mixed>
     */
    public function written(string $table, array $key): array
    {
        return $this->placed->attributes(PortalHydrationValues::slot($table, $key));
    }

    public function refuse(string $reason): void
    {
        $this->ledger->refuse($reason);
    }

    /**
     * Seal one target table once its writer has finished with it, so the trail says when the feed last
     * moved anything there.
     */
    public function record(string $table): void
    {
        $this->ledger->reconcile($table);
    }

    /**
     * What the run has done so far: the per-table counters, the reported rows and the audit entries behind
     * them, which is what a receipt is made of.
     */
    public function ledger(): PortalHydrationLedger
    {
        return $this->ledger;
    }

    /**
     * @param  array<string, mixed>  $key
     * @param  array<string, mixed>  $attributes
     */
    private function insert(string $slot, string $table, array $key, array $attributes): ?string
    {
        $this->ledger->count($table, 'created');
        if (! $this->writes) {
            // One placeholder per record, not per table: a shared one would preview two courses as one row.
            return $this->placed->remember($slot, "pending:{$table}:".PortalHydrationValues::key($key), $key + $attributes);
        }

        $now = now();
        DB::table($table)->insertOrIgnore(
            ['id' => (string) Str::uuid7()] + $key + $attributes + ['created_at' => $now, 'updated_at' => $now]
        );

        // Whether this run or one that raced it placed the row, the key resolves to exactly one record now.
        $stored = DB::table($table)->where($key)->value('id');
        if ($stored === null) {
            $this->refuse("{$table} ".PortalHydrationValues::key($key).': the record did not appear after the insert.');

            return null;
        }

        return $this->placed->remember($slot, (string) $stored, $key + $attributes);
    }

    /**
     * @param  array<string, mixed>  $key
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $parents
     * @param  array<string, mixed>  $existing
     */
    private function reconcile(string $view, string $slot, string $table, array $key, array $attributes, array $parents, array $existing): string
    {
        $id = (string) $existing['id'];
        $this->placed->remember($slot, $id, $key + $attributes);
        $moved = $this->movedParents($table, $key, $attributes, $parents, $existing);
        if ($moved !== []) {
            return $id;
        }

        $changed = [];
        foreach ($attributes as $field => $value) {
            if (! PortalHydrationValues::same($existing[$field] ?? null, $value)) {
                $changed[$field] = $value;
            }
        }

        if ($changed === []) {
            $this->ledger->count($table, 'skipped');

            return $id;
        }

        $this->ledger->count($table, 'updated');
        if (! $this->writes) {
            return $id;
        }

        DB::table($table)->where('id', $id)->update($changed + ['updated_at' => now()]);
        $this->ledger->correct($view, $table, $id, $changed);

        return $id;
    }

    /**
     * A parent the portal would move is reported and left alone; the record still resolves, since the rest
     * of the run hangs its children off the row the desk already has.
     *
     * @param  array<string, mixed>  $key
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $parents
     * @param  array<string, mixed>  $existing
     * @return list<string>
     */
    private function movedParents(string $table, array $key, array $attributes, array $parents, array $existing): array
    {
        // A key column is what this record was found by, so the feed cannot disagree with it about a parent.
        $guards = array_values(array_diff($parents, array_keys($key)));
        $moved = array_values(array_filter($guards, function (string $field) use ($existing, $attributes): bool {
            return ! PortalHydrationValues::same($existing[$field] ?? null, $attributes[$field] ?? null);
        }));

        if ($moved !== []) {
            $this->refuse("{$table} ".PortalHydrationValues::key($key).': the portal would move its '.implode(', ', $moved).', which this feed does not decide.');
        }

        return $moved;
    }
}
