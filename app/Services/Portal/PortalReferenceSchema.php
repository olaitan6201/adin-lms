<?php

namespace App\Services\Portal;

use RuntimeException;

/**
 * The name a disposable copy of the published extract may take, and the shape it has to be written in.
 *
 * The reference database is a local stand-in for the portal's schema, so the builder drops it and recreates it by
 * name — the one place the feed can destroy a database, on a name read out of a dump rather than out of a
 * register. Both halves of that question are answered here: the text must be a bare identifier with no room for a
 * statement to hide in, and it must not name anything this application already writes to.
 */
final class PortalReferenceSchema
{
    /** Schemas the server itself owns, which no reference name may take. */
    private const RESERVED = ['information_schema', 'mysql', 'performance_schema', 'sys'];

    /** An unqualified database name, with no room for a statement to hide in. */
    private const NAME = '/^[A-Za-z0-9_]{1,64}$/';

    /**
     * @throws RuntimeException when the name is not safe to replace
     */
    public static function assertDisposable(string $schema): void
    {
        if (! preg_match(self::NAME, $schema) || in_array(strtolower($schema), self::RESERVED, true)) {
            throw new RuntimeException("{$schema} is not a usable portal reference schema name.");
        }

        if (in_array($schema, self::appOwned(), true)) {
            throw new RuntimeException("{$schema} holds records this application writes, so the reference loader will not replace it.");
        }
    }

    /** A schema name as the client reads it, with any quote mark the published text carried removed. */
    public static function quote(string $identifier): string
    {
        return '`'.str_replace('`', '', $identifier).'`';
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
}
