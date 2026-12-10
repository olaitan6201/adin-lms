<?php

namespace App\Services\Portal;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Drives the mysql client against the server that hosts the local portal reference.
 *
 * The dumps are multi-row INSERT scripts with embedded newlines and phpMyAdmin statement markers, which
 * is not something to re-split in PHP, so the file goes to the client over stdin. Credentials reach the
 * client through a 0600 defaults file rather than argv, where a password would be readable in the
 * process list of every other user on the machine.
 */
final class PortalReferenceMysql
{
    /** Schemas the server itself owns, which no reference name may take. */
    private const RESERVED = ['information_schema', 'mysql', 'performance_schema', 'sys'];

    /** An unqualified database name, with no room for a statement to hide in. */
    private const SCHEMA_NAME = '/^[A-Za-z0-9_]{1,64}$/';

    private ?string $defaultsFile = null;

    /**
     * @param  array{host?: string, port?: string, username?: string, password?: string}  $credentials
     */
    public function __construct(private readonly array $credentials) {}

    /**
     * The portal connection's own credentials when it has them, otherwise the server account the LMS is
     * already using: on a development machine both databases live on one local server, and the load
     * command is what makes the portal credentials worth having.
     *
     * @return array{host: string, port: string, username: string, password: string, shared: bool}
     */
    public static function credentials(): array
    {
        $portal = (array) config('database.connections.portal', []);
        $local = (array) config('database.connections.mysql', []);
        $shared = ! filled($portal['username'] ?? null);
        $source = $shared ? $local : $portal;

        return [
            'host' => (string) ($source['host'] ?? '127.0.0.1'),
            'port' => (string) ($source['port'] ?? '3306'),
            'username' => (string) ($source['username'] ?? 'root'),
            'password' => (string) ($source['password'] ?? ''),
            'shared' => $shared,
        ];
    }

    public static function assertClient(): void
    {
        if (! Process::forever()->quietly()->run(['mysql', '--version'])->successful()) {
            throw new RuntimeException('The mysql client is not installed, so the reference dumps cannot be loaded.');
        }
    }

    /**
     * A helper binary, run without the portal credentials. Returns the problem text, or an empty string
     * when the command succeeded.
     *
     * @param  list<string>  $command
     */
    public static function runExternal(array $command): string
    {
        $result = Process::forever()->quietly()->run($command);

        return $result->successful() ? '' : (trim($result->errorOutput()) ?: trim($result->output()));
    }

    /**
     * Recreate one reference schema empty, so a second load rebuilds the copy instead of colliding with
     * the first. The exported view section cannot be replayed over its own output: the stand-in table
     * statements run before the real views exist, and MySQL leaves a view in place when asked to
     * `DROP TABLE IF EXISTS` its name, so the collision is only removable at schema level.
     *
     * These are disposable local copies of a published extract, never a live database, so the name is
     * checked against everything this application could otherwise be pointing at.
     */
    public function recreateSchema(string $schema): void
    {
        self::assertDisposable($schema);
        $quoted = self::quote($schema);
        $this->statement("DROP DATABASE IF EXISTS {$quoted};");
        $this->statement("CREATE DATABASE {$quoted} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");
    }

    /**
     * @throws RuntimeException when the name is not safe to replace
     */
    public static function assertDisposable(string $schema): void
    {
        if (! preg_match(self::SCHEMA_NAME, $schema) || in_array(strtolower($schema), self::RESERVED, true)) {
            throw new RuntimeException("{$schema} is not a usable portal reference schema name.");
        }

        if (in_array($schema, self::appOwned(), true)) {
            throw new RuntimeException("{$schema} holds records this application writes, so the reference loader will not replace it.");
        }
    }

    /**
     * Every database name an LMS connection already writes to, across the configured servers.
     *
     * @return list<string>
     */
    private static function appOwned(): array
    {
        $names = [];
        foreach ((array) config('database.connections') as $name => $connection) {
            if (! str_starts_with($name, 'portal')) {
                $names[] = (string) ($connection['database'] ?? '');
            }
        }

        return array_values(array_filter($names));
    }

    /**
     * @param  string|null  $schema  the database the script's unqualified names resolve against
     * @param  string  $stage  which part of the reference this is, so a failure names itself
     */
    public function import(string $sql, ?string $schema = null, string $stage = 'script'): void
    {
        $this->run($sql, $schema, [], $stage);
    }

    /**
     * A single query, as tab-separated rows without the header line.
     *
     * @return list<string>
     */
    public function query(string $sql): array
    {
        $output = trim($this->run($sql, null, ['--batch', '--raw', '--skip-column-names'], 'verification query'));

        return $output === '' ? [] : explode("\n", $output);
    }

    public function cleanup(): void
    {
        if ($this->defaultsFile !== null && is_file($this->defaultsFile)) {
            File::delete($this->defaultsFile);
        }

        $this->defaultsFile = null;
    }

    /**
     * @param  list<string>  $extra
     */
    private function run(string $sql, ?string $schema = null, array $extra = [], string $stage = 'script'): string
    {
        $command = array_merge(['mysql', '--defaults-extra-file='.$this->defaults(), ...$extra], $schema === null ? [] : [$schema]);
        $result = Process::forever()->input($sql)->run($command);

        if (! $result->successful()) {
            throw new RuntimeException("Loading the portal {$stage} failed: ".(trim($result->errorOutput()) ?: 'the mysql client returned an error.'));
        }

        return $result->output();
    }

    private function statement(string $sql): void
    {
        $this->run($sql, null, [], 'schema');
    }

    private function defaults(): string
    {
        if ($this->defaultsFile !== null) {
            return $this->defaultsFile;
        }

        $lines = [
            '[client]',
            'host='.$this->credentials['host'],
            'port='.$this->credentials['port'],
            'user='.$this->credentials['username'],
            'password='.$this->quoteValue($this->credentials['password'] ?? ''),
            'default-character-set=utf8mb4',
        ];

        $path = tempnam(sys_get_temp_dir(), 'portal-reference-');
        if ($path === false) {
            throw new RuntimeException('No temporary directory is available for the portal client defaults.');
        }

        File::put($path, implode("\n", $lines)."\n");
        chmod($path, 0600);
        $this->defaultsFile = $path;

        return $path;
    }

    private function quoteValue(string $value): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }

    private static function quote(string $identifier): string
    {
        return '`'.str_replace('`', '', $identifier).'`';
    }
}
