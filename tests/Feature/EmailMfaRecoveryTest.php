<?php

namespace Tests\Feature;

use App\Enums\MfaMethod;
use App\Mail\MfaCodeMail;
use App\Models\Credential;
use App\Models\LoginEvent;
use App\Services\Security\BackupCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\AuthenticatorFlows;
use Tests\Support\EmailMfaFlows;
use Tests\TestCase;

final class EmailMfaRecoveryTest extends TestCase
{
    use AuthenticatorFlows, EmailMfaFlows, RefreshDatabase;

    public function test_email_backup_recovery_preserves_method_reissues_email_code_and_rotates_codes(): void
    {
        $this->freezeSecond();
        Mail::fake();
        $user = $this->privilegedUser();
        $this->signIn($user);
        $this->chooseEmail();
        $this->post('/security/challenge/email-code', ['code' => $this->lastEmailCode()])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.backup-codes'));
        $oldCodes = $this->get('/security/backup-codes')->assertOk()->viewData('page')['props']['codes'];
        $this->post('/security/backup-codes', ['acknowledged' => 1])->assertRedirect(route('insights.dashboard'));
        $this->post('/logout');
        $this->signIn($user);
        $this->get('/dashboard')->assertRedirect(route('security.challenge'));

        $this->post('/security/challenge/backup-code', ['backup_code' => $oldCodes[0]])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.challenge'));
        $this->assertSame(MfaMethod::Email, $user->fresh()->mfa_method);
        $this->assertSame(0, Credential::where('user_id', $user->id)->whereIn('kind', ['totp', 'email_code', 'backup_code'])->count());
        $this->assertDatabaseHas('login_events', ['user_id' => $user->id, 'outcome' => 'mfa.backup_used']);

        $page = $this->get('/security/challenge')->assertOk()->viewData('page');
        $this->assertSame('setup', $page['props']['stage']);
        $this->assertSame('email', $page['props']['method']);
        $this->assertSame(MfaMethod::Email->recoveryNotice(), $page['props']['notice']);
        $this->assertSame($user->email, $page['props']['email']['address']);
        $this->assertTrue($page['props']['email']['sent']);
        Mail::assertSent(MfaCodeMail::class, 2);
        $recoveryCode = $this->lastEmailCode();

        $this->post('/security/challenge/method', ['method' => 'authenticator'])->assertForbidden();
        $this->assertSame(MfaMethod::Email, $user->fresh()->mfa_method);
        $enrolledBefore = LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.email_enrolled')->count();
        $this->post('/security/challenge/email-code', ['code' => $recoveryCode])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.backup-codes'));
        $this->assertSame(MfaMethod::Email, $user->fresh()->mfa_method);
        $this->assertDatabaseHas('login_events', ['user_id' => $user->id, 'outcome' => 'mfa.email_accepted']);
        $this->assertSame($enrolledBefore, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.email_enrolled')->count());

        $newCodes = $this->get('/security/backup-codes')->assertOk()->viewData('page')['props']['codes'];
        $this->assertCount(10, $newCodes);
        $this->assertSame([], array_intersect($oldCodes, $newCodes));
        $this->assertSame(10, Credential::where('user_id', $user->id)->where('kind', 'backup_code')->whereNotNull('expires_at')->count());
        $this->post('/security/backup-codes', ['acknowledged' => 1])->assertRedirect(route('insights.dashboard'));
        $this->assertSame(10, Credential::where('user_id', $user->id)->where('kind', 'backup_code')->whereNull('expires_at')->count());
        $this->assertFalse(app(BackupCodes::class)->recover($user, $oldCodes[1]));
        $this->assertDatabaseHas('login_events', ['user_id' => $user->id, 'outcome' => 'mfa.backup_failed']);
    }
}
