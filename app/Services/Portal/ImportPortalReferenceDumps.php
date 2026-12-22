<?php

namespace App\Services\Portal;

use RuntimeException;

/**
 * Builds a portal reference copy, for the publisher handoff rather than for the application.
 *
 * No Artisan command reaches this any more: a running LMS must never provision the schema it reads, and a
 * consumer that can build the base tables is a consumer that holds them. The class stays because it is the
 * worked statement of what the publisher has to repair in an exported view script — the phantom definer, the
 * one branch of `staff_role_assignments` that is not SQL, and the collation both branches must share. A DBA
 * rebuilding a local reference runs it from the framework's own shell:
 * `php artisan tinker --execute 'app(\App\Services\Portal\ImportPortalReferenceDumps::class)->load();'`.
 *
 * The published views select from a base schema while living in the read-only one, so both must exist on one
 * server before a single view can resolve. Only the view schema is ever configured: the export names its own base
 * on every table it reads, so {@see PortalViewDdl::bases()} supplies it. The export contains no CREATE DATABASE
 * and no USE statement, so each script is loaded against its own default database. Neither dump is touched on
 * disk: the base schema goes in verbatim and the view script is filtered in memory by PortalViewDdl.
 */
final class ImportPortalReferenceDumps
{
    private const ENGINES = ['mysql', 'mariadb'];

    public function __construct(private readonly PortalReferenceDumpFiles $files) {}

    /**
     * @param  string|null  $baseDump  the portal's own tables, exported under the name the vendor shipped
     * @param  string|null  $viewDump  the published views, which is the schema the feed reads
     * @return array<string, mixed>
     */
    public function load(?string $baseDump = null, ?string $viewDump = null, bool $dryRun = false): array
    {
        $paths = [
            'base' => $this->files->find($baseDump, 'base', 'portail'),
            'views' => $this->files->find($viewDump, 'views', 'portalro'),
        ];
        $extract = $this->read($paths['base']);
        $export = $this->read($paths['views']);
        $schemas = ['base' => $this->base($export), 'view' => $this->approved()];
        if ($schemas['base'] === $schemas['view']) {
            throw new RuntimeException(
                'The portal reference needs two schemas: the base extract and the published views cannot both be '.$schemas['base'].'.'
            );
        }

        $script = PortalViewDdl::rewrite($export, $schemas['base']);
        $credentials = PortalReferenceMysql::credentials();

        if ($dryRun) {
            return [
                'writes' => false,
                'schemas' => $schemas,
                'files' => $paths,
                'rewrite' => $script['report'],
                'account' => $credentials['shared'] ? 'the LMS server account' : 'the portal account',
            ];
        }

        $this->assertEngine($extract);
        PortalReferenceMysql::assertClient();
        $client = new PortalReferenceMysql($credentials);

        try {
            $client->recreateSchema($schemas['base']);
            $client->recreateSchema($schemas['view']);
            $client->import($extract, $schemas['base'], 'base schema');
            $client->import($script['sql'], $schemas['view'], 'view schema');
            $verified = $this->verify($client, $schemas['view']);
        } finally {
            $client->cleanup();
        }

        return [
            'writes' => true,
            'schemas' => $schemas,
            'files' => $paths,
            'rewrite' => $script['report'],
            'account' => $credentials['shared'] ? 'the LMS server account' : 'the portal account',
            'credentials_shared' => $credentials['shared'],
            'verified' => $verified,
        ];
    }

    /**
     * The schema the published views are built into, which is the one name the application also reads. A
     * build with no approved name would land the views wherever the dump account happens to start.
     */
    private function approved(): string
    {
        $view = PortalFeedBoundary::approvedDatabase();
        if ($view === '') {
            throw new RuntimeException(
                'The published views have no approved database to build into (set PORTAL_VIEW_DATABASE).'
            );
        }

        return $view;
    }

    /**
     * The schema the published views read, taken from the script that points at it. Anything other than exactly
     * one is a dump this loader cannot place: two bases means a script whose views do not share a source, and no
     * base means the script resolves wherever it runs, which leaves the extract with no schema to go in.
     */
    private function base(string $export): string
    {
        $bases = PortalViewDdl::bases($export);
        if (count($bases) !== 1) {
            $stated = $bases === [] ? 'names no schema of its own' : 'reads '.implode(' and ', $bases);

            throw new RuntimeException(
                "The published view script {$stated}, so the reference builder cannot name the base schema to build beside ".$this->approved().'.'
            );
        }

        PortalReferenceSchema::assertDisposable($bases[0]);

        return $bases[0];
    }

    private function assertEngine(string $extract): void
    {
        $driver = (string) config('database.connections.portal.driver', 'mysql');
        if (! in_array($driver, self::ENGINES, true)) {
            throw new RuntimeException(
                "portal:load-reference builds a MySQL-family reference database, but the portal connection uses {$driver}."
            );
        }

        if (! str_contains($extract, 'CREATE TABLE `users`')) {
            throw new RuntimeException('The base dump does not look like the portal schema the views read from.');
        }
    }

    /**
     * @return array{views: int, not_invoker: int, empty: list<string>, rows: array<string, int>}
     */
    private function verify(PortalReferenceMysql $client, string $schema): array
    {
        $guard = str_replace("'", "''", $schema);
        $shape = explode("\t", $client->query(
            "SELECT COUNT(*), COALESCE(SUM(security_type <> 'INVOKER'), 0)"
            ." FROM information_schema.views WHERE table_schema = '{$guard}';"
        )[0] ?? '0	0');
        $rows = [];
        foreach ($client->query($this->tally($schema)) as $line) {
            [$view, $count] = array_pad(explode("\t", $line), 2, '0');
            $rows[$view] = (int) $count;
        }

        return [
            'views' => (int) $shape[0],
            'not_invoker' => (int) ($shape[1] ?? 0),
            'empty' => array_keys(array_filter($rows, fn (int $count): bool => $count === 0)),
            'rows' => $rows,
        ];
    }

    /**
     * One pass over every published view, which is what proves the cross-schema definitions resolve: an
     * unresolvable view raises MySQL error 1449 or 1146 here instead of during hydration.
     */
    private function tally(string $schema): string
    {
        $quoted = '`'.str_replace('`', '', $schema).'`';
        $branches = [];
        foreach (PortalViewContract::views() as $view) {
            $branches[] = "SELECT '{$view}' AS `feed_view`, COUNT(*) AS `rows_read` FROM {$quoted}.`{$view}`";
        }

        return implode(' UNION ALL ', $branches).';';
    }

    private function read(string $path): string
    {
        $sql = file_get_contents($path);
        if ($sql === false) {
            throw new RuntimeException("The portal dump at {$path} could not be read.");
        }

        return $sql;
    }
}
