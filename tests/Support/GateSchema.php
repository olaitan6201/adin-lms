<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * The database a proof may wipe, for the tests that have to rebuild a schema rather than roll a transaction back.
 *
 * The suite's own database is shared by every test in the process and migrated once, so a class that drops its
 * tables takes the rest of the run down with it. On the throwaway SQLite file the suite usually runs on, that is
 * invisible: the connection is discarded at the end of the test and the in-memory database goes with it. A server
 * answers a `drop table` by committing, so the same class would leave its fixtures behind for every test that came
 * after, and the schema it rebuilt would be the only one the following tests found.
 *
 * {@see tests/operations/engines.sh} provisions the disposable database named by `DB_GATE_DATABASE` for exactly
 * this purpose; pointing the default connection at it lets a schema-walking proof keep the sentences the
 * application writes — which name no connection — while it wipes a database nobody else is reading.
 */
trait GateSchema
{
    private const GATE = 'gate-schema';

    /**
     * Leaves the suite on its own connection when there is nothing to hand out: the SQLite database the ordinary
     * run uses is thrown away per test, so repointing it would only hide which connection a proof actually wrote.
     */
    protected function openGateSchema(): void
    {
        $driver = (string) config('database.default');

        if (! in_array($driver, ['mysql', 'pgsql'], true) || env('DB_GATE_DATABASE') === null) {
            return;
        }

        config([
            'database.default' => self::GATE,
            'database.connections.'.self::GATE => array_merge((array) config('database.connections.'.$driver), [
                'database' => (string) env('DB_GATE_DATABASE'),
            ]),
        ]);
        DB::purge(self::GATE);
    }
}
