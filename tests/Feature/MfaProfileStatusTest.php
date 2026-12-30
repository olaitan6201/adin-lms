<?php

namespace Tests\Feature;

use App\Models\Credential;
use App\Models\LoginEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AuthenticatorFlows;
use Tests\Support\EmailMfaFlows;
use Tests\TestCase;

final class MfaProfileStatusTest extends TestCase
{
    use AuthenticatorFlows, EmailMfaFlows, RefreshDatabase;

    public function test_profile_reports_locked_email_method_and_regeneration_requires_a_verified_session(): void
    {
        $this->freezeSecond();
        $user = $this->privilegedUser();
        $oldCodes = $this->lockEmail($user);
        $this->actingAs($user)->withSession(['security.mfa_user' => $user->id]);

        $page = $this->get('/profile')->assertOk()->viewData('page');
        $this->assertSame('Account/Profile', $page['component']);
        $security = $page['props']['security'];
        $this->assertFalse($security['authenticatorActive']);
        $this->assertSame('email', $security['mfaMethod']);
        $this->assertTrue($security['mfaActive']);
        $this->assertSame(10, $security['backupCodesRemaining']);
        $this->assertTrue($security['canRegenerate']);
        $this->assertNull($security['newBackupCodes']);

        $this->post('/security/backup-codes/regenerate')
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));
        $page = $this->get('/profile')->assertOk()->viewData('page');
        $newCodes = $page['props']['security']['newBackupCodes'];
        $this->assertCount(10, $newCodes);
        $this->assertSame([], array_intersect($oldCodes, $newCodes));
        $this->assertSame('email', $page['props']['security']['mfaMethod']);
        $this->assertSame(10, $page['props']['security']['backupCodesRemaining']);
        $this->assertSame(10, Credential::where('user_id', $user->id)->where('kind', 'backup_code')->whereNull('expires_at')->count());
        $this->assertDatabaseHas('login_events', ['user_id' => $user->id, 'outcome' => 'mfa.backup_regenerated']);

        $this->actingAs($user)->withSession(['security.mfa_user' => null]);
        $this->post('/security/backup-codes/regenerate')->assertRedirect(route('security.challenge'));
        $this->get('/profile')->assertRedirect(route('security.challenge'));
        $this->assertSame(1, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.backup_regenerated')->count());
    }

    public function test_profile_without_mfa_reports_no_method_or_regeneration(): void
    {
        $user = User::factory()->create();
        $page = $this->actingAs($user)->get('/profile')->assertOk()->viewData('page');
        $security = $page['props']['security'];
        $this->assertFalse($security['authenticatorActive']);
        $this->assertNull($security['mfaMethod']);
        $this->assertFalse($security['mfaActive']);
        $this->assertSame(0, $security['backupCodesRemaining']);
        $this->assertFalse($security['canRegenerate']);
        $this->assertNull($security['newBackupCodes']);
    }
}
