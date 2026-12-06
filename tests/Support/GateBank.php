<?php

namespace Tests\Support;

use App\Models\QuestionBank;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Row locking harness for the tests that have to watch PostgreSQL decide a race. SQLite has no row locks, so
 * a lock test run there passes whether or not the code locks anything; these need the real thing.
 *
 * `RefreshDatabase` cannot serve that purpose: its single rolled-back transaction is the only connection the
 * test sees, so nothing else can hold a row against it. This trait points the application at a throwaway
 * database named by `DB_GATE_DATABASE`, commits its fixtures there, and opens a second connection to the same
 * database to hold a row:
 * `createdb gate_freeze && DB_CONNECTION=pgsql DB_GATE_DATABASE=gate_freeze vendor/bin/phpunit --filter BankFreezeLock`.
 *
 * The held lock is `FOR SHARE`, which is the discriminator: it blocks the exclusive `FOR UPDATE` a writer
 * takes on the bank row, and is compatible with the key-share lock a plain foreign-key insert takes. A writer
 * that never locks the bank therefore finishes instead of waiting, and the test fails.
 */
trait GateBank
{
    private const GATE = 'gate-bank';

    private const HOLDER = 'gate-bank-holder';

    /**
     * Skip when the suite is on its usual SQLite, then rebuild the gate database so the fixture rows this
     * test commits are visible to the second connection. Purging both connections also drops any lock, and
     * any `lock_timeout`, left behind by a test that failed before it released one.
     */
    private function openGateDatabase(): void
    {
        if (config('database.default') !== 'pgsql' || env('DB_GATE_DATABASE') === null) {
            $this->markTestSkipped('Row locking needs the PostgreSQL database named by DB_GATE_DATABASE.');
        }

        config([
            'database.default' => self::GATE,
            'database.connections.'.self::GATE => $this->gateSettings(),
            'database.connections.'.self::HOLDER => $this->gateSettings(),
        ]);
        DB::purge(self::GATE);
        DB::purge(self::HOLDER);
        $this->artisan('migrate:fresh', ['--database' => self::GATE, '--force' => true])->assertSuccessful();
    }

    /** The gate cluster's own settings, aimed at the database this file is allowed to wipe. */
    private function gateSettings(): array
    {
        return array_merge((array) config('database.connections.pgsql'), [
            'database' => (string) env('DB_GATE_DATABASE'),
        ]);
    }

    /**
     * Hold the bank's row on the second connection and let the application's writer wait only a moment for
     * it, so a path that does lock the bank fails here instead of hanging the suite.
     */
    private function holdBankRow(QuestionBank $bank): void
    {
        $holder = DB::connection(self::HOLDER);
        $holder->beginTransaction();
        $holder->table('question_banks')->where('id', $bank->id)->sharedLock()->get(['id']);
        DB::connection(self::GATE)->statement("set lock_timeout = '500ms'");
    }

    private function releaseBankRow(): void
    {
        DB::connection(self::HOLDER)->rollback();
        DB::connection(self::GATE)->statement('set lock_timeout = 0');
    }

    /**
     * The write has to be the thing that gives up on the row. Without the exception handler, the driver's
     * lock-timeout error reaches the test rather than turning into a page the assertions guess at.
     */
    private function assertWaitsForTheBankRow(callable $write): void
    {
        $this->withoutExceptionHandling();
        try {
            $write();
            $this->fail('The write answered while another connection held the bank row.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('canceling statement due to lock timeout', $e->getMessage());
        } finally {
            $this->withExceptionHandling();
        }
    }
}
