<?php

namespace Tests\Feature;

use App\Enums\MfaMethod;
use App\Mail\MfaCodeMail;
use App\Models\Credential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\AuthenticatorFlows;
use Tests\Support\EmailMfaFlows;
use Tests\TestCase;

final class MfaMethodEnforcementTest extends TestCase
{
    use AuthenticatorFlows, EmailMfaFlows, RefreshDatabase;

    public function test_email_locked_account_refuses_method_switch_and_authenticator_verification(): void
    {
        $this->freezeSecond();
        Mail::fake();
        $user = $this->privilegedUser();
        $this->lockEmail($user);
        $this->signIn($user);

        $this->post('/security/challenge/method', ['method' => 'authenticator'])->assertForbidden();
        $this->post('/security/challenge', ['code' => '000000'])->assertForbidden();
        $this->assertSame(MfaMethod::Email, $user->fresh()->mfa_method);
        $this->assertDatabaseMissing('credentials', ['user_id' => $user->id, 'kind' => 'totp']);
        $this->assertDatabaseMissing('login_events', ['user_id' => $user->id, 'outcome' => 'mfa.failed']);
    }

    public function test_authenticator_locked_account_refuses_email_verification_sending_and_switching(): void
    {
        $this->freezeSecond();
        Mail::fake();
        $user = $this->privilegedUser();
        $this->lockAuthenticator($user);
        $this->signIn($user);

        $this->post('/security/challenge/method', ['method' => 'email'])->assertForbidden();
        $this->post('/security/challenge/email-code', ['code' => '123456'])->assertForbidden();
        $this->post('/security/challenge/email-code/send')->assertForbidden();
        $this->assertSame(MfaMethod::Authenticator, $user->fresh()->mfa_method);
        $this->assertSame(0, Credential::where('user_id', $user->id)->where('kind', 'email_code')->count());
        Mail::assertNotSent(MfaCodeMail::class);
    }
}
