<?php

namespace App\Services\Portal;

/**
 * The shape a configured portal feed must have before a single query opens against it.
 *
 * The published views are read-only only as long as the connection lands on the database the portal
 * publishes them in, on an account that holds nothing else. A typo that points PORTAL_DATABASE at the
 * portal's own base schema, or a PORTAL_USERNAME borrowed from the LMS, turns every later guard into a
 * formality — the views resolve either way, so no read ever looks wrong. These assertions are checked
 * against configuration alone, which is what lets a refusal arrive before the server is dialled.
 *
 * The approved database is named separately from the connection target on purpose. Nothing here is a
 * security mechanism by itself: a database account that already holds the base schema reads it whatever
 * this file says, so the named value also stands as the record of what a DBA was asked to grant.
 */
final class PortalFeedBoundary
{
    /** Drivers whose published views sit in the schema the connection's own `database` names. */
    private const SERVERS = ['mysql', 'mariadb', 'pgsql', 'postgresql', 'sqlsrv'];

    /**
     * The first reason this configuration is not the approved published view feed, or null when it is.
     */
    public static function violation(): ?string
    {
        $name = self::connectionName();
        $connection = config("database.connections.{$name}");

        if (! is_array($connection)) {
            return "the portal connection \"{$name}\" is not defined";
        }

        if ($name === (string) config('database.default')) {
            return "the portal connection \"{$name}\" is the LMS's own database connection";
        }

        $database = trim((string) ($connection['database'] ?? ''));
        if ($database === '') {
            return "the portal connection \"{$name}\" has no database (set PORTAL_DATABASE)";
        }

        $approved = self::approvedDatabase();
        if ($approved === '') {
            return 'no published view database is approved (set PORTAL_VIEW_DATABASE to the database the portal publishes its views in)';
        }

        if (self::isServer($connection) && $database !== $approved) {
            return "the portal connection reads {$database}, which is not the approved published view database {$approved}";
        }

        if (! self::hasAccount($connection)) {
            return "the portal connection \"{$name}\" has no username (set PORTAL_USERNAME)";
        }

        return self::reusesLmsAccount($connection)
            ? 'the portal connection reads as the LMS database account, which holds more than the published views'
            : null;
    }

    public static function connectionName(): string
    {
        return (string) config('portal.connection', 'portal');
    }

    /** The database this installation approved as the published view feed, blank when nobody named one. */
    public static function approvedDatabase(): string
    {
        $approved = config('portal.view_database');

        return is_string($approved) ? trim($approved) : '';
    }

    /**
     * Whether an account this installation configures for its own registers is the one the feed would dial.
     *
     * Every connection is weighed and not just the default one: a queue, a session store or a reporting handle
     * pointed at the LMS holds what the LMS granted it, so a feed reading as any of them reads with more than the
     * published views even when it was not handed the application's own credentials.
     *
     * @param  array<string, mixed>  $connection
     */
    private static function reusesLmsAccount(array $connection): bool
    {
        if (! self::isServer($connection)) {
            return false;
        }

        $username = trim((string) ($connection['username'] ?? ''));

        return $username !== '' && in_array($username, self::lmsAccounts(), true);
    }

    /**
     * The accounts this installation hands to its own databases, which are never the one a DBA granted the views.
     *
     * @return list<string>
     */
    private static function lmsAccounts(): array
    {
        $held = [];
        foreach ((array) config('database.connections') as $name => $settings) {
            $configured = (array) $settings;
            if ($name === self::connectionName() || ! self::isServer($configured)) {
                continue;
            }

            $account = trim((string) ($configured['username'] ?? ''));
            if ($account !== '') {
                $held[] = $account;
            }
        }

        return $held;
    }

    /**
     * A file-backed stand-in needs no account; anything server-backed does, because an empty username
     * would otherwise fall through to whatever default the driver happens to try.
     *
     * @param  array<string, mixed>  $connection
     */
    private static function hasAccount(array $connection): bool
    {
        return ! self::isServer($connection) || filled($connection['username'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $connection
     */
    private static function isServer(array $connection): bool
    {
        return in_array((string) ($connection['driver'] ?? ''), self::SERVERS, true);
    }
}
