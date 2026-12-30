<?php

namespace Tests\Feature;

use App\Enums\MfaMethod;
use App\Models\Credential;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MfaMethodBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_marks_only_unlocked_accounts_with_an_active_authenticator(): void
    {
        $active = User::factory()->create();
        Credential::forceCreate(['user_id' => $active->id, 'kind' => 'totp', 'protected_value' => 'active-totp', 'expires_at' => null]);
        $pending = User::factory()->create();
        Credential::forceCreate(['user_id' => $pending->id, 'kind' => 'totp', 'protected_value' => 'pending-totp', 'expires_at' => now()->addMinutes(10)]);
        $email = User::factory()->create();
        Credential::forceCreate(['user_id' => $email->id, 'kind' => 'email_code', 'protected_value' => 'email-code', 'expires_at' => now()->addMinutes(10)]);
        $lockedEmail = User::factory()->create();
        User::whereKey($lockedEmail->id)->update(['mfa_method' => MfaMethod::Email->value]);
        Credential::forceCreate(['user_id' => $lockedEmail->id, 'kind' => 'totp', 'protected_value' => 'locked-email-totp', 'expires_at' => null]);
        $plain = User::factory()->create();

        $migration = require database_path('migrations/2026_12_30_000100_add_mfa_method_to_users.php');
        $migration->up();

        $this->assertSame(MfaMethod::Authenticator, $active->fresh()->mfa_method);
        $this->assertNull($pending->fresh()->mfa_method);
        $this->assertNull($email->fresh()->mfa_method);
        $this->assertSame(MfaMethod::Email, $lockedEmail->fresh()->mfa_method);
        $this->assertNull($plain->fresh()->mfa_method);
    }
}
