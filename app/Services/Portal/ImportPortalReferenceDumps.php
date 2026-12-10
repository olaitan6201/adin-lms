<?php

namespace App\Services\Portal;

use RuntimeException;

/**
 * Builds the local portal reference the feed reads from.
 *
 * The 21 published views select from `myyoujmp_portail` while living in `myyoujmp_portalro`, so both
 * schemas must exist on one server before a single view can resolve. The export contains no CREATE
 * DATABASE and no USE statement, so the schema names come from config and each script is loaded against
 * its own default database. Neither dump is touched on disk: the base schema goes in verbatim and the
 * view script is filtered in memory by PortalViewDdl.
 */
final class ImportPortalReferenceDumps
{
    private const ENGINES = ['mysql', 'mariadb'];

    /**
     * @return array<string, mixed>
     */
    public function load(?string $portail = null, ?string $portalro = null, bool $dryRun = false): array
    {
        $schemas = [
            'source' => (string) config('portal.source_schema'),
            'view' => (string) config('portal.view_schema'),
        ];
        if ($schemas['source'] === $schemas['view']) {
            throw new RuntimeException(
                'The portal reference needs two schemas: the base extract and the published views cannot both be '.$schemas['source'].'.'
            );
        }

        $files = [
            'portail' => $this->dump($portail, 'portail'),
            'portalro' => $this->dump($portalro, 'portalro'),
        ];
        $base = $this->read($files['portail']);
        $script = PortalViewDdl::rewrite($this->read($files['portalro']));
        $credentials = PortalReferenceMysql::credentials();

        if ($dryRun) {
            return [
                'writes' => false,
                'schemas' => $schemas,
                'files' => $files,
                'rewrite' => $script['report'],
                'account' => $credentials['shared'] ? 'the LMS server account' : 'the portal account',
            ];
        }

        $this->assertEngine($base);
        PortalReferenceMysql::assertClient();
        $client = new PortalReferenceMysql($credentials);

        try {
            $client->recreateSchema($schemas['source']);
            $client->recreateSchema($schemas['view']);
            $client->import($base, $schemas['source'], 'base schema');
            $client->import($script['sql'], $schemas['view'], 'view schema');
            $verified = $this->verify($client, $schemas['view']);
        } finally {
            $client->cleanup();
        }

        return [
            'writes' => true,
            'schemas' => $schemas,
            'files' => $files,
            'rewrite' => $script['report'],
            'account' => $credentials['shared'] ? 'the LMS server account' : 'the portal account',
            'credentials_shared' => $credentials['shared'],
            'verified' => $verified,
        ];
    }

    private function assertEngine(string $base): void
    {
        $driver = (string) config('database.connections.portal.driver', 'mysql');
        if (! in_array($driver, self::ENGINES, true)) {
            throw new RuntimeException(
                "portal:load-reference builds a MySQL-family reference database, but the portal connection uses {$driver}."
            );
        }

        if (! str_contains($base, 'CREATE TABLE `users`')) {
            throw new RuntimeException('The base dump does not look like the portal source schema.');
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

    private function dump(?string $path, string $kind): string
    {
        $candidate = $this->expand($path ?? rtrim((string) config('portal.dump_directory'), '/').'/myyoujmp_'.$kind.'.sql');
        if (str_ends_with($candidate, '.zip')) {
            $candidate = $this->unpack($candidate, $kind);
        }

        if (! is_file($candidate) || ! is_readable($candidate)) {
            throw new RuntimeException(
                "No {$kind} dump at {$candidate}. Pass --{$kind}=/path/to/myyoujmp_{$kind}.sql or put it in the portal dump directory."
            );
        }

        return $candidate;
    }

    private function expand(string $path): string
    {
        if (! str_starts_with($path, '~')) {
            return $path;
        }

        return (string) (getenv('HOME') ?: getcwd()).substr($path, 1);
    }

    private function unpack(string $zip, string $kind): string
    {
        if (! is_file($zip)) {
            throw new RuntimeException("No {$kind} dump archive at {$zip}. Pass --{$kind}=/path/to/myyoujmp_{$kind}.sql.zip.");
        }

        $target = sys_get_temp_dir().'/portal-'.$kind.'-'.getmypid();
        $result = PortalReferenceMysql::runExternal(['unzip', '-o', '-q', $zip, '-d', $target]);
        if ($result !== '') {
            throw new RuntimeException("The {$kind} archive could not be unpacked: {$result}");
        }

        $found = glob($target.'/*.sql') ?: [];

        return $found[0] ?? throw new RuntimeException("The {$kind} archive holds no .sql file.");
    }
}
