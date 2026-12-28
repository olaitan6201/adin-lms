<?php

namespace App\Services\Identity;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AccountLookup
{
    private const CANONICAL_COLUMN = 'email_canonical';

    public function loginId(string $identifier): ?string
    {
        $accounts = $this->emailQuery($identifier)
            ->orWhereHas('student', fn (Builder $q) => $q->where('matric_number', $identifier))
            ->orWhereHas('lecturer', fn (Builder $q) => $q->where('staff_number', $identifier))
            ->limit(2)->pluck('id');

        return $accounts->count() === 1 ? $accounts->first() : null;
    }

    public function emailQuery(string $email): Builder
    {
        // The address is canonicalised as a function over the column rather than by tidying the parameter. MySQL's
        // unique index compares case-insensitively, so a plain equality there reaches a row written before the
        // User::$email mutator existed; SQLite and PostgreSQL compare exactly, and would report such a row as no
        // account at all — a person whose stored address carries a capital could neither sign in nor recover one.
        // Trimming matches the mutator, so one spelling of an address is one account on every engine.
        // `2026_12_24_190000_index_canonical_account_email` indexes this exact expression on MySQL,
        // PostgreSQL and SQLite, and the generated column this query names on MariaDB.
        if ($this->usesCanonicalColumn()) {
            return User::query()->where(self::CANONICAL_COLUMN, User::canonicalEmail($email));
        }

        $column = User::query()->getQuery()->getGrammar()->wrap('email');

        return User::query()->whereRaw('lower(trim('.$column.')) = ?', [User::canonicalEmail($email)]);
    }

    private function usesCanonicalColumn(): bool
    {
        $connection = User::query()->getConnection();
        $driver = $connection->getDriverName();

        return $driver === 'mariadb' || ($driver === 'mysql' && $connection->isMaria());
    }
}
