<?php

namespace Tests\Support;

use App\Services\Portal\PortalViewContract;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Stands the institutional feed up on a real PostgreSQL cluster for the tests that need one.
 *
 * A published view is a view over tables the portal owns, read through an account that holds nothing else, and the
 * questions these tests ask — whether a walk holds one snapshot while a publisher commits beside it — cannot be
 * posed to a file: SQLite has no per-transaction snapshot to keep or lose, and no second writer to race. So the
 * cluster is built the way the feed is found in service: this connection is the portal's owner and publishes, a
 * second connection reads the view as the grant-only account the reader is aimed at.
 *
 * `bash tests/operations/rehearse.sh pgsql suite` starts that cluster and names it. By hand, over any cluster this
 * shell may own: `createdb qa_portal && createuser qa_portal_ro`, then run the test with DB_CONNECTION=pgsql,
 * PORTAL_GATE_DATABASE=qa_portal and PORTAL_GATE_ROLE=qa_portal_ro in the environment.
 */
trait GatePortal
{
    private const FEED = 'portal_engine';

    private const PUBLISHER = 'portal_publisher';

    private const VIEW = 'faculties';

    private const BASE = 'portal_faculties';

    private bool $gate = false;

    /**
     * Aim the reader at the view under the read-only account and keep the owning connection for the publisher,
     * then skip when neither is named: an ordinary suite run has no cluster to ask.
     */
    private function openPortalFeed(): void
    {
        $database = (string) env('PORTAL_GATE_DATABASE');
        $account = (string) env('PORTAL_GATE_ROLE');
        if (config('database.default') !== 'pgsql' || $database === '' || $account === '') {
            $this->markTestSkipped('A published view snapshot needs the PostgreSQL database named by PORTAL_GATE_DATABASE and the account named by PORTAL_GATE_ROLE.');
        }

        $engine = array_merge((array) config('database.connections.pgsql'), ['database' => $database, 'password' => '']);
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
            $columns[] = '"'.$column.'" '.$this->portalColumn($column);
        }

        $publisher = $this->publisher();
        $publisher->statement('drop view if exists "'.self::VIEW.'" cascade');
        $publisher->statement('drop table if exists "'.self::BASE.'" cascade');
        $publisher->statement('create table "'.self::BASE.'" ('.implode(', ', $columns).')');
        $publisher->statement('create view "'.self::VIEW.'" as select * from "'.self::BASE.'"');
        $publisher->statement('grant select on "'.self::VIEW.'" to "'.$account.'"');
    }

    private function portalColumn(string $name): string
    {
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

        $this->publisher()->statement('drop view if exists "'.self::VIEW.'" cascade');
        $this->publisher()->statement('drop table if exists "'.self::BASE.'" cascade');
        DB::purge(self::FEED);
        DB::purge(self::PUBLISHER);
        $this->gate = false;
    }
}
