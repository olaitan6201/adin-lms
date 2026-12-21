<?php

namespace Tests\Support;

use App\Services\Portal\PortalViewContract;
use Illuminate\Support\Facades\DB;

/**
 * Stands the institutional feed up locally for a test.
 *
 * The published objects are views over a second schema, which sqlite cannot express, so the fixture
 * writes them as plain tables on a second named in-memory connection. Laravel caches one PDO per
 * connection name, so the default :memory: database that RefreshDatabase owns is never touched and no
 * test can reach a real portal server. Standing the feed up twice in one test is a no-op, so a replay can
 * hydrate the rows a previous call already published.
 */
final class PortalFeed
{
    public const CONNECTION = 'portal_test';

    public static function fixture(): string
    {
        return base_path('tests/Fixtures/Portal/portal-view-tables.sql');
    }

    public static function boot(): void
    {
        config([
            'database.connections.'.self::CONNECTION => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
            'portal.connection' => self::CONNECTION,
            'portal.view_database' => 'portalro_test',
        ]);

        $connection = DB::connection(self::CONNECTION);
        if ($connection->getSchemaBuilder()->hasTable('faculties')) {
            return;
        }

        $connection->unprepared((string) file_get_contents(self::fixture()));
    }

    public static function disconnect(): void
    {
        DB::purge(self::CONNECTION);
        config(['database.connections.'.self::CONNECTION => null]);
    }

    /**
     * Rows for one view, with the revision tail filled when the caller only cares about the fields.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function insert(string $view, array $rows): array
    {
        $columns = PortalViewContract::columns($view);
        $written = [];
        foreach ($rows as $index => $row) {
            $row += ['source_revision' => $index + 1, 'last_seen_at' => '2026-12-01 09:00:00'];
            $unknown = array_diff(array_keys($row), $columns);
            if ($unknown !== []) {
                throw new \InvalidArgumentException("Portal view {$view} publishes no ".implode(', ', $unknown).'.');
            }

            $written[] = $row;
        }

        DB::connection(self::CONNECTION)->table($view)->insert($written);

        return $written;
    }

    /**
     * A row the institution has changed since the last fetch: the same natural key, a higher revision.
     *
     * A published view carries one row per record, so a correction reaches the LMS as that row rewritten
     * rather than as a second row beside it, and the revision only ever rises.
     *
     * @param  array<string, mixed>  $key
     * @param  array<string, mixed>  $changed
     */
    public static function republish(string $view, array $key, array $changed): void
    {
        $table = DB::connection(self::CONNECTION)->table($view);
        $revision = (int) (clone $table)->where($key)->max('source_revision');

        $table->where($key)->update($changed + [
            'source_revision' => $revision + 1,
            'last_seen_at' => '2026-12-08 09:00:00',
        ]);
    }

    /**
     * A row the publisher stopped exporting: the record left the view rather than changing shape inside it.
     *
     * @param  array<string, mixed>  $key
     */
    public static function stopExporting(string $view, array $key): void
    {
        DB::connection(self::CONNECTION)->table($view)->where($key)->delete();
    }
}
