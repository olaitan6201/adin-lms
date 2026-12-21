<?php

namespace App\Services\Portal;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * How one portal record is set down in a register: find it by its own key, then write only what the feed owns.
 *
 * A row is placed against the natural key its target already uses rather than a surrogate this application
 * invented, so a replay lands on the row the last load wrote and the demo registers keep their own codes
 * beside it. The feed may correct a description it owns; it never moves a record to a different parent,
 * because parentage is a decision a person makes on a desk, not news a feed brings. A record left in the
 * shape an officer gave it is marked disputed in {@see PortalPlacedRecords}, which is how a writer that has
 * to name that parent learns to stop.
 *
 * A dry run resolves every row the same way and reports the same counters, which is what makes the preview
 * worth reading before a real load. Nothing is written, so a record that does not exist yet is carried
 * forward as a placeholder its own children hang off.
 */
final class PortalHydrationPlacement
{
    public function __construct(
        private readonly bool $writes,
        private readonly PortalHydrationLedger $ledger,
        private readonly PortalPlacedRecords $placed,
    ) {}

    /**
     * Place one record and return the identifier the feed uses for it from here on.
     *
     * @param  array<string, mixed>  $key  the target's natural key columns
     * @param  array<string, mixed>  $attributes  the columns the feed owns and may change
     * @param  list<string>  $parents  attributes naming a place in the hierarchy, which the feed never moves
     */
    public function place(string $view, string $table, array $key, array $attributes, array $parents): ?string
    {
        $slot = PortalHydrationValues::slot($table, $key);
        if ($this->placed->holds($slot)) {
            return $this->placed->id($slot);
        }

        // A child of a preview placeholder cannot be in the registers, and a uuid column would refuse the
        // lookup outright, so it is read as absent and carried forward the way its parent was.
        $existing = PortalHydrationValues::provisional($key)
            ? null
            : DB::table($table)->where($key)
                ->when($this->writes && in_array($table, ['curricula', 'course_revisions'], true), fn ($query) => $query->lockForUpdate())
                ->first();
        if ($existing === null) {
            return $this->insert($slot, $table, $key, $attributes);
        }

        return $this->reconcile($view, $slot, $table, $key, $attributes, $parents, (array) $existing);
    }

    /**
     * @param  array<string, mixed>  $key
     * @param  array<string, mixed>  $attributes
     */
    private function insert(string $slot, string $table, array $key, array $attributes): ?string
    {
        if (! $this->writes) {
            $this->ledger->count($table, 'created');

            // One placeholder per record, not per table: a shared one would preview two courses as one row.
            return $this->placed->remember($slot, PortalHydrationValues::PENDING."{$table}:".PortalHydrationValues::key($key), $key + $attributes);
        }

        $now = now();
        DB::table($table)->insertOrIgnore(
            ['id' => (string) Str::uuid7()] + $key + $attributes + ['created_at' => $now, 'updated_at' => $now]
        );

        // Whether this run or one that raced it placed the row, the key resolves to exactly one record now. A
        // write the constraints refused is counted as nothing: a receipt cannot claim a row it does not hold.
        $stored = DB::table($table)->where($key)->value('id');
        if ($stored === null) {
            $message = "{$table} ".PortalHydrationValues::key($key).': a constraint these registers enforce refused the row.';
            $this->ledger->refuse($message);

            return null;
        }

        $this->ledger->count($table, 'created');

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
        if ($this->movedParents($slot, $table, $key, $attributes, $parents, $existing) !== []) {
            $this->placed->remember($slot, $id, $existing);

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
     * A parent the portal would move is reported and left alone. The record is marked disputed so its
     * children are not written against a shape the desk, not the feed, chose.
     *
     * @param  array<string, mixed>  $key
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $parents
     * @param  array<string, mixed>  $existing
     * @return list<string>
     */
    private function movedParents(string $slot, string $table, array $key, array $attributes, array $parents, array $existing): array
    {
        // A key column is what this record was found by, so the feed cannot disagree with it about a parent.
        $guards = array_values(array_diff($parents, array_keys($key)));
        $moved = array_values(array_filter($guards, function (string $field) use ($existing, $attributes): bool {
            return ! PortalHydrationValues::same($existing[$field] ?? null, $attributes[$field] ?? null);
        }));

        if ($moved !== []) {
            $this->placed->dispute($slot, $moved);
            $names = implode(', ', $moved);
            $this->ledger->refuse("{$table} ".PortalHydrationValues::key($key).": the portal would move its {$names}, which this feed does not decide.");
        }

        return $moved;
    }
}
