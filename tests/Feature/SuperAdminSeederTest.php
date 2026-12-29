<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\RoleCode;
use App\Enums\ScopeType;
use App\Models\RoleGrant;
use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;
use LogicException;
use Tests\TestCase;

final class SuperAdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_first_super_admin_with_password_and_console_grant(): void
    {
        $this->seedInteractively('Root.Admin@Example.test', 'Root Administrator', 'correct-horse-battery')
            ->expectsOutputToContain('User UUID:')
            ->expectsOutputToContain('Next, sign in at /login and set up your authenticator and backup codes.')
            ->assertSuccessful();

        $user = User::where('email', 'root.admin@example.test')->sole();
        $this->assertSame('Root Administrator', $user->full_name);
        $this->assertSame(AccountStatus::Active, $user->status);
        $this->assertTrue(Hash::check('correct-horse-battery', $user->password_hash));
        $this->assertTrue(RoleGrant::where('user_id', $user->id)
            ->whereHas('role', fn (Builder $query) => $query->where('code', RoleCode::SuperAdmin))
            ->whereHas('accessScope', fn (Builder $query) => $query->where('scope_key', ScopeType::Institution->key()))
            ->exists());
        $this->assertDatabaseHas('audit_logs', [
            'subject_key' => 'users:'.$user->id,
            'action' => 'role.granted',
            'actor_id' => null,
        ]);
    }

    public function test_reseeding_does_not_prompt_or_change_the_existing_super_admin(): void
    {
        $this->seedInteractively('root.admin@example.test', 'Root Administrator', 'correct-horse-battery')->assertSuccessful();
        $user = User::where('email', 'root.admin@example.test')->sole();
        $grantId = RoleGrant::where('user_id', $user->id)->sole()->id;
        $passwordHash = $user->password_hash;

        $this->artisan('db:seed', ['--class' => SuperAdminSeeder::class])->assertSuccessful();

        $this->assertDatabaseCount('users', 1);
        $this->assertSame($passwordHash, $user->fresh()->password_hash);
        $this->assertSame($grantId, RoleGrant::where('user_id', $user->id)->sole()->id);
    }

    public function test_seeder_rejects_weak_passwords_and_mismatched_confirmation_without_creating_an_account(): void
    {
        try {
            $this->seedInteractively('root.admin@example.test', 'Root Administrator', 'too-short')->assertFailed();
            $this->fail('A weak password should be rejected.');
        } catch (LogicException) {
            $this->assertDatabaseCount('users', 0);
        }

        try {
            $this->artisan('db:seed', ['--class' => SuperAdminSeeder::class])
                ->expectsQuestion('Super-admin email address', 'root.admin@example.test')
                ->expectsQuestion('Super-admin full name', 'Root Administrator')
                ->expectsQuestion('Password (at least 12 characters)', 'correct-horse-battery')
                ->expectsQuestion('Confirm password', 'different-horse-battery')
                ->assertFailed();
            $this->fail('A mismatched confirmation should be rejected.');
        } catch (LogicException) {
            $this->assertDatabaseCount('users', 0);
        }
    }

    public function test_seeder_rejects_an_email_that_already_has_an_account(): void
    {
        User::factory()->create(['email' => 'existing@example.test']);

        try {
            $this->seedInteractively('Existing@Example.test', 'Existing Account', 'correct-horse-battery')->assertFailed();
            $this->fail('An existing email should be rejected.');
        } catch (LogicException) {
            $this->assertDatabaseCount('users', 1);
            $this->assertDatabaseCount('role_grants', 0);
        }
    }

    private function seedInteractively(string $email, string $name, string $password, ?string $confirmation = null): PendingCommand
    {
        return $this->artisan('db:seed', ['--class' => SuperAdminSeeder::class])
            ->expectsQuestion('Super-admin email address', $email)
            ->expectsQuestion('Super-admin full name', $name)
            ->expectsQuestion('Password (at least 12 characters)', $password)
            ->expectsQuestion('Confirm password', $confirmation ?? $password);
    }
}
