<?php

namespace Database\Seeders;

use App\Enums\RoleCode;
use App\Enums\ScopeType;
use App\Models\RoleGrant;
use App\Models\User;
use App\Services\Authority\ChangeRoleGrant;
use App\Services\Identity\AccountLookup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use LogicException;

class SuperAdminSeeder extends Seeder
{
    public function run(ChangeRoleGrant $grants, AccountLookup $lookup): void
    {
        $this->callSilent(AuthoritySeeder::class);

        if ($this->superAdminExists()) {
            $this->report('A super-admin already exists; no changes were made.');

            return;
        }

        [$email, $name, $password] = $this->credentials();
        $this->validateCredentials($email, $name, $password);
        $email = User::canonicalEmail($email);

        if ($lookup->emailQuery($email)->exists()) {
            throw new LogicException('An account already uses this email. Use authority:grant <user-uuid> super_admin institution instead.');
        }

        $user = DB::transaction(function () use ($email, $name, $password, $grants): User {
            $user = User::create([
                'full_name' => $name,
                'email' => $email,
                'password_hash' => Hash::make($password),
            ]);
            $grants->apply($user->id, RoleCode::SuperAdmin, ScopeType::Institution->key(), false);

            return $user;
        });

        $this->report("Super-admin created: {$user->email}");
        $this->report("User UUID: {$user->id}");
        $this->report("Next, issue an authenticator: php artisan security:issue-authenticator {$user->id}");
        $this->report('Deliver the secret privately, then sign in at /login.');
    }

    private function superAdminExists(): bool
    {
        return RoleGrant::whereHas(
            'role',
            fn (Builder $query) => $query->where('code', RoleCode::SuperAdmin),
        )->exists();
    }

    /** @return array{string, string, string} */
    private function credentials(): array
    {
        if (! isset($this->command)) {
            throw new LogicException('Run this seeder from an interactive console.');
        }

        $email = trim((string) $this->command->ask('Super-admin email address'));
        $name = trim((string) $this->command->ask('Super-admin full name'));
        $password = (string) $this->command->secret('Password (at least 12 characters)');
        $confirmation = (string) $this->command->secret('Confirm password');
        if ($password !== $confirmation) {
            throw new LogicException('The passwords do not match.');
        }

        return [$email, $name, $password];
    }

    private function validateCredentials(string $email, string $name, string $password): void
    {
        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password],
            [
                'email' => ['required', 'email', 'max:191'],
                'name' => ['required', 'string', 'max:191'],
                'password' => ['required', 'string', Password::min(12), function (string $attribute, string $value, \Closure $fail): void {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('Use at most 72 bytes and no null characters.');
                    }
                }],
            ],
        );
        if ($validator->fails()) {
            throw new LogicException($validator->errors()->first());
        }
    }

    private function report(string $message): void
    {
        if (isset($this->command)) {
            $this->command->line($message);
        }
    }
}
