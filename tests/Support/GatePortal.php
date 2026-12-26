<?php

namespace Tests\Support;

use App\Services\Portal\PortalViewContract;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Stands the institutional feed up on a real server cluster for the tests that need one.
 *
 * A published view is a view over tables the portal owns, read through an account that holds nothing else, and the
 * questions these tests ask — whether a walk holds one snapshot while a publisher commits beside it — cannot be
 * posed to a file: SQLite has no per-transaction snapshot to keep or lose, and no second writer to race. So the
 * cluster is built the way the feed is found in service: this connection is the portal's owner and publishes, a
 * second connection reads the view as the grant-only account the reader is aimed at.
 *
 * `bash tests/operations/rehearse.sh pgsql suite` and `... mysql suite` start that cluster and name it, because a
 * grant the institution's DBA wrote on either engine has to be read the way that engine spells it — MySQL quotes
 * identifiers differently, refuses a table with other words, and names an account by the host it dials from. By
 * hand, over any cluster this shell may own: create the feed database and a read-only account holding nothing but
 * `select` on the view, then run the test with DB_CONNECTION, PORTAL_GATE_DATABASE and PORTAL_GATE_ROLE in the
 * environment.
 */
trait GatePortal
{
    private const FEED = 'portal_engine';

    private const PUBLISHER = 'portal_publisher';

    private const VIEW = 'faculties';

    private const BASE = 'portal_faculties';

    private bool $gate = false;

    private string $feedEngine = 'pgsql';

    /**
     * Aim the reader at the view under the read-only account and keep the owning connection for the publisher,
     * then skip when neither is named: an ordinary suite run has no cluster to ask.
     */
    private function openPortalFeed(): void
    {
        $database = (string) env('PORTAL_GATE_DATABASE');
        $account = (string) env('PORTAL_GATE_ROLE');
        $driver = (string) config('database.default');
        if (! in_array($driver, ['mysql', 'pgsql'], true) || $database === '' || $account === '') {
            $this->markTestSkipped('A published view snapshot needs a server engine, the feed database named by PORTAL_GATE_DATABASE and the account named by PORTAL_GATE_ROLE.');
        }

        $this->feedEngine = $driver;
        $engine = array_merge((array) config('database.connections.'.$driver), ['database' => $database, 'password' => '']);
        config([
            'database.connections.'.self::PUBLISHER => $engine,
            'database.connections.'.self::FEED => array_merge($engine, ['username' => $account]),
            'portal.connection' => self::FEED,
            'portal.view_database' => $database,
        ]);

        $this->buildPortalFeed($account);
        $this->gate = true;
    }

    /** The view exactly as the contract publishes it, over a table the feed account is never granted. */
    private function buildPortalFeed(string $account): void
    {
        $columns = [];
        foreach (PortalViewContract::columns(self::VIEW) as $column) {
            $columns[] = $this->named($column).' '.$this->portalColumn($column);
        }

        $publisher = $this->publisher();
        $publisher->statement($this->drop('view', self::VIEW));
        $publisher->statement($this->drop('table', self::BASE));
        $publisher->statement('create table '.$this->named(self::BASE).' ('.implode(', ', $columns).')');
        $publisher->statement('create view '.$this->named(self::VIEW).' as select * from '.$this->named(self::BASE));
        $publisher->statement('grant select on '.$this->grantable(self::VIEW).' to '.$this->grantee($account));
    }

    /** An identifier as the engine under the gate quotes one. */
    private function named(string $identifier): string
    {
        return $this->feedEngine === 'mysql' ? '`'.$identifier.'`' : '"'.$identifier.'"';
    }

    /** MySQL has no cascade clause; PostgreSQL needs one to take the view before the table under it. */
    private function drop(string $kind, string $object): string
    {
        return 'drop '.$kind.' if exists '.$this->named($object).($this->feedEngine === 'mysql' ? '' : ' cascade');
    }

    /**
     * The relation a grant names. MySQL scopes a grant to its database because the account holds nothing else,
     * while PostgreSQL resolves the relation through the schema the connection already search_pathed to.
     */
    private function grantable(string $object): string
    {
        return $this->feedEngine === 'mysql'
            ? $this->named((string) env('PORTAL_GATE_DATABASE')).'.'.$this->named($object)
            : $this->named($object);
    }

    /** The published view, quoted the way this engine wants a relation named in a sentence. */
    private function feedView(): string
    {
        return $this->named(self::VIEW);
    }

    /** The table the portal owns beneath the view, which the feed account is never granted. */
    private function feedTable(): string
    {
        return $this->named(self::BASE);
    }

    /** The account as this engine names a grantee: MySQL records one per host it may dial from. */
    private function grantee(string $account): string
    {
        return $this->feedEngine === 'mysql' ? "'".$account."'@'localhost'" : '"'.$account.'"';
    }

    /** How this engine refuses the feed account a table the view stands on. */
    private function refusalMessage(): string
    {
        return $this->feedEngine === 'mysql' ? 'command denied to user' : 'permission denied for table';
    }

    /**
     * The words this engine uses to refuse the feed account an object it holds nothing on. An account that does
     * not own a relation is turned away two different ways: MySQL names the missing privilege on the statement,
     * PostgreSQL says the account is not the owner. Neither is a syntax error, which is what the phrase is for.
     *
     * @return list<string>
     */
    private function privilegeRefusal(): array
    {
        return $this->feedEngine === 'mysql'
            ? ['command denied to user', 'access denied for user']
            : ['permission denied', 'must be owner'];
    }

    private function portalColumn(string $name): string
    {
        if ($this->feedEngine === 'mysql') {
            return match ($name) {
                'source_revision' => 'bigint',
                'last_seen_at' => 'datetime',
                default => 'text',
            };
        }

        return match ($name) {
            'source_revision' => 'bigint',
            'last_seen_at' => 'timestamptz',
            default => 'text',
        };
    }

    /** A register of faculties, each at its own replay counter, committed by the publisher. */
    private function publishFaculties(int $count): void
    {
        $rows = [];
        for ($step = 1; $step <= $count; $step++) {
            $rows[] = $this->faculty($this->facultyCode($step), 'Faculty '.$step, $step);
        }

        $this->publisher()->table(self::BASE)->insert($rows);
    }

    private function publishFaculty(string $code, string $name, int $revision): void
    {
        $this->publisher()->table(self::BASE)->insert($this->faculty($code, $name, $revision));
    }

    /**
     * The faculty the publisher has rewritten in place, which the published view carries as one row rather than
     * two, because a view holds one row per record.
     */
    private function rewriteFaculty(string $code, string $name, int $revision): void
    {
        $this->publisher()->table(self::BASE)->where('faculty_code', $code)->update([
            'name' => $name,
            'source_revision' => $revision,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function faculty(string $code, string $name, int $revision): array
    {
        return [
            'faculty_code' => $code,
            'name' => $name,
            'status' => 'active',
            'source_revision' => $revision,
            'last_seen_at' => '2026-12-01 09:00:00',
        ];
    }

    /** One faculty as the view names it, padded so the identifier orders the way the counter does. */
    private function facultyCode(int $step): string
    {
        return 'FAC'.str_pad((string) $step, 3, '0', STR_PAD_LEFT);
    }

    /** How many rows the published view shows to the account the feed reads as. */
    private function feedCount(string $table): int
    {
        return DB::connection(self::FEED)->table($table)->count();
    }

    private function publisher(): ConnectionInterface
    {
        return DB::connection(self::PUBLISHER);
    }

    /** Leave nothing on the cluster for the next run to trip over. */
    private function dropPortalFeed(): void
    {
        if (! $this->gate) {
            return;
        }

        $this->publisher()->statement($this->drop('view', self::VIEW));
        $this->publisher()->statement($this->drop('table', self::BASE));
        DB::purge(self::FEED);
        DB::purge(self::PUBLISHER);
        $this->gate = false;
    }
}
