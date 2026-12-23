<?php

namespace Tests\Support;

use App\Models\QuestionBank;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Row locking harness for the tests that have to watch a real engine decide a race. SQLite has no row locks, so
 * a lock test run there passes whether or not the code locks anything; these need the real thing, on either server
 * the application supports.
 *
 * `RefreshDatabase` cannot serve that purpose: its single rolled-back transaction is the only connection the
 * test sees, so nothing else can hold a row against it. This trait points the application at a throwaway
 * database named by `DB_GATE_DATABASE`, commits its fixtures there, and opens a second connection to the same
 * database to hold a row:
 * `createdb gate_freeze && DB_CONNECTION=pgsql DB_GATE_DATABASE=gate_freeze vendor/bin/phpunit --filter BankFreezeLock`.
 * The group runs the same way against InnoDB, whose own gate database `tests/operations/engines.sh` provisions:
 * `DB_CONNECTION=mysql DB_GATE_DATABASE=qa_gate vendor/bin/phpunit --group row-lock`.
 *
 * The held lock is `FOR SHARE`, which is the discriminator: it blocks the exclusive `FOR UPDATE` a writer
 * takes on the bank row, and is compatible with the key-share lock a plain foreign-key insert takes. A writer
 * that never locks the bank therefore finishes instead of waiting, and the test fails. Laravel's `sharedLock()`
 * reaches that clause on PostgreSQL and `lock in share mode` on MySQL, which InnoDB treats the same way against
 * an exclusive lock; the wait each engine gives up on is named by {@see waitBriefly()} below.
 */
trait GateBank
{
    private const GATE = 'gate-bank';

    private const HOLDER = 'gate-bank-holder';

    /**
     * Skip when the suite is on its usual SQLite, then rebuild the gate database so the fixture rows this
     * test commits are visible to the second connection. Purging both connections also drops any lock, and
     * any lock timeout, left behind by a test that failed before it released one.
     */
    private function openGateDatabase(): void
    {
        $driver = (string) config('database.default');
        if (! in_array($driver, ['mysql', 'pgsql'], true) || env('DB_GATE_DATABASE') === null) {
            $this->markTestSkipped('Row locking needs a real engine, named by DB_GATE_DATABASE.');
        }

        $settings = $this->gateSettings($driver);
        config([
            'database.default' => self::GATE,
            'database.connections.'.self::GATE => $settings,
            'database.connections.'.self::HOLDER => $settings,
        ]);
        DB::purge(self::GATE);
        DB::purge(self::HOLDER);
        $this->artisan('migrate:fresh', ['--database' => self::GATE, '--force' => true])->assertSuccessful();
    }

    /** The gate cluster's own settings, aimed at the database this file is allowed to wipe. */
    private function gateSettings(string $driver): array
    {
        return array_merge((array) config('database.connections.'.$driver), [
            'database' => (string) env('DB_GATE_DATABASE'),
        ]);
    }

    /**
     * Which server the gate was opened on. Every lock clause is portable, but the words the engine answers with
     * and the shortest wait it accepts are not.
     */
    private function gateDriver(): string
    {
        return (string) config('database.connections.'.self::GATE.'.driver');
    }

    /**
     * Let the writer give up on a held row after a moment, so a path that does not lock fails here instead of
     * hanging the suite. PostgreSQL bounds a statement; InnoDB bounds a row wait, and its shortest is a second.
     */
    private function waitBriefly(string $connection = self::GATE): void
    {
        $statement = $this->gateDriver() === 'mysql' ? 'set innodb_lock_wait_timeout = 1' : "set lock_timeout = '500ms'";
        DB::connection($connection)->statement($statement);
    }

    private function stopWaiting(string $connection = self::GATE): void
    {
        $statement = $this->gateDriver() === 'mysql' ? 'set innodb_lock_wait_timeout = default' : 'set lock_timeout = 0';
        DB::connection($connection)->statement($statement);
    }

    /** The engine's own account of a statement that gave up on a row another connection was holding. */
    private function lockWaitMessage(): string
    {
        return $this->gateDriver() === 'mysql' ? 'Lock wait timeout exceeded' : 'canceling statement due to lock timeout';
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
        $this->waitBriefly();
    }

    private function releaseBankRow(): void
    {
        DB::connection(self::HOLDER)->rollback();
        $this->stopWaiting();
    }

    /**
     * The write has to be the thing that gives up on the row. Without the exception handler, the driver's
     * lock-timeout error reaches the test rather than turning into a page the assertions guess at. A writer nested
     * inside a second transaction is reported by the framework as a concurrency failure it rolled the transaction
     * back for, which on MySQL carries the same words in another class.
     */
    private function assertWaitsForTheBankRow(callable $write): void
    {
        $this->withoutExceptionHandling();
        try {
            $write();
            $this->fail('The write answered while another connection held the bank row.');
        } catch (DeadlockException|QueryException $e) {
            $this->assertStringContainsString($this->lockWaitMessage(), $e->getMessage());
        } finally {
            $this->withExceptionHandling();
        }
    }
}
