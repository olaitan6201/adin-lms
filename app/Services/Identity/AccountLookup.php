<?php

namespace App\Services\Identity;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AccountLookup
{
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
        // The User::$email mutator already stores canonical values, so canonicalising the parameter rather than
        // the column keeps users_email_unique usable on the sign-in path. Wrapping the column also made the
        // comparison case-sensitive in a way the unique index is not, which turned any row written around the
        // mutator into a second account the lookup reports as ambiguous.
        return User::query()->where('email', User::canonicalEmail($email));
    }
}
