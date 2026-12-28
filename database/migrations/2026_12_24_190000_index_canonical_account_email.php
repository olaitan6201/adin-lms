<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An index over the canonical form of an account address, so signing in can seek rather than walk.
 *
 * `AccountLookup::emailQuery` compares `lower(trim(email))` to the canonicalised parameter because the unique index is
 * case-insensitive on MySQL but exact on SQLite and PostgreSQL: without the functions, an address stored with a
 * capital before the model mutator existed answers to neither sign-in nor password recovery on two of the three
 * engines, and a second account could be provisioned beside it. Canonicalising the column made that lookup a full scan
 * of `users`, the hottest table on the platform and the first one an unauthenticated visitor reaches.
 *
 * MySQL, PostgreSQL and SQLite index the expression — MySQL and PostgreSQL need the extra parentheses, SQLite does
 * not — so the predicate and the index carry the same text. MariaDB has no expression indexes, so there the canonical
 * form is an invisible persistent generated column with its own index, which `AccountLookup` names on MariaDB.
 * Adding a functional secondary index rewrites no rows on MySQL, PostgreSQL and SQLite; MariaDB materialises the
 * generated column and indexes it in one pass.
 *
 * The unique index is deliberately left alone. Making uniqueness case-folded as well would be the stronger rule, but it
 * has to be dropped before it can be replaced, and an address already stored twice on PostgreSQL would fail the new
 * constraint and abort the migration against live data. That belongs beside a deduplication pass, not inside an index.
 */
return new class extends Migration
{
    private const INDEX = 'users_email_canonical_idx';

    private const COLUMN = 'email_canonical';

    private const CANONICAL = 'lower(trim(email))';

    public function up(): void
    {
        if (Schema::hasIndex('users', self::INDEX)) {
            return;
        }

        if ($this->isMariaDb()) {
            DB::statement('ALTER TABLE users ADD COLUMN '.self::COLUMN.' VARCHAR(191) AS ('.self::CANONICAL.') PERSISTENT INVISIBLE');
            DB::statement('ALTER TABLE users ADD INDEX '.self::INDEX.' ('.self::COLUMN.')');

            return;
        }

        DB::statement($this->create());
    }

    public function down(): void
    {
        if (! Schema::hasIndex('users', self::INDEX)) {
            return;
        }

        $drop = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)
            ? 'ALTER TABLE users DROP INDEX '.self::INDEX
            : 'DROP INDEX '.self::INDEX;

        DB::statement($drop);

        if ($this->isMariaDb() && Schema::hasColumn('users', self::COLUMN)) {
            DB::statement('ALTER TABLE users DROP COLUMN '.self::COLUMN);
        }
    }

    private function create(): string
    {
        return match (DB::getDriverName()) {
            'mysql' => 'ALTER TABLE users ADD INDEX '.self::INDEX.' (('.self::CANONICAL.'))',
            'pgsql' => 'CREATE INDEX '.self::INDEX.' ON users (('.self::CANONICAL.'))',
            default => 'CREATE INDEX '.self::INDEX.' ON users ('.self::CANONICAL.')',
        };
    }

    private function isMariaDb(): bool
    {
        $driver = DB::getDriverName();

        return $driver === 'mariadb' || ($driver === 'mysql' && DB::connection()->isMaria());
    }
};
