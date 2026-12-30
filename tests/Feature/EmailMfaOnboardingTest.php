<?php

namespace Tests\Feature;

use App\Enums\MfaMethod;
use App\Mail\MfaCodeMail;
use App\Models\Credential;
use App\Models\LoginEvent;
use App\Services\Security\EmailOtpEnrollment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\AuthenticatorFlows;
use Tests\Support\EmailMfaFlows;
use Tests\TestCase;

final class EmailMfaOnboardingTest extends TestCase
{
    use AuthenticatorFlows, EmailMfaFlows, RefreshDatabase;

    public function test_choose_stage_exposes_both_options_and_email_setup_queues_the_first_code(): void
    {
        $this->freezeSecond();
        Mail::fake();
        $user = $this->privilegedUser();
        $this->signIn($user);

        $page = $this->get('/security/challenge')->assertOk()->viewData('page');
        $this->assertSame('Security/Challenge', $page['component']);
        $this->assertSame('choose', $page['props']['stage']);
        $this->assertNull($page['props']['method']);
        $this->assertNull($page['props']['setup']);
        $this->assertNull($page['props']['email']);
        $this->assertNull($page['props']['notice']);
        $this->assertDatabaseMissing('credentials', ['user_id' => $user->id, 'kind' => 'email_code']);
        $this->assertDatabaseMissing('login_events', ['user_id' => $user->id, 'outcome' => 'mfa.email_issued']);

        $this->chooseEmail();
        $this->assertSame('email', $this->app['session']->get('security.mfa_pending_method'));
        $this->assertNull($user->fresh()->mfa_method);
        $this->assertDatabaseHas('login_events', ['user_id' => $user->id, 'outcome' => 'mfa.email_issued']);
        Mail::assertSent(MfaCodeMail::class, 1);
        $code = $this->lastEmailCode();
        $credential = Credential::where('user_id', $user->id)->where('kind', 'email_code')->sole();
        $this->assertTrue($credential->expires_at->equalTo(now()->addMinutes(EmailOtpEnrollment::TTL_MINUTES)));
        $this->assertStringNotContainsString($code, $credential->protected_value);
        $this->assertStringNotContainsString($code, LoginEvent::where('user_id', $user->id)->get()->toJson());

        $page = $this->get('/security/challenge')->assertOk()->viewData('page');
        $this->assertSame('setup', $page['props']['stage']);
        $this->assertSame('email', $page['props']['method']);
        $this->assertNull($page['props']['setup']);
        $this->assertSame($user->email, $page['props']['email']['address']);
        $this->assertTrue($page['props']['email']['sent']);
        $this->assertSame($credential->expires_at->format(\DateTimeInterface::ATOM), $page['props']['email']['expires_at']);
        $this->assertGreaterThan(0, $page['props']['email']['resend_available_in']);
    }

    public function test_verified_email_code_locks_method_regenerates_session_and_issues_backup_codes(): void
    {
        $this->freezeSecond();
        Mail::fake();
        $user = $this->privilegedUser();
        $this->signIn($user);
        $this->chooseEmail();
        $code = $this->lastEmailCode();
        $before = $this->app['session']->getId();

        $this->post('/security/challenge/email-code', ['code' => $code])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.backup-codes'));
        $this->assertNotSame($before, $this->app['session']->getId());
        $this->assertSame(MfaMethod::Email, $user->fresh()->mfa_method);
        $this->assertNull($this->app['session']->get('security.mfa_pending_method'));
        $this->assertSame(0, Credential::where('user_id', $user->id)->where('kind', 'email_code')->count());
        $this->assertSame(10, Credential::where('user_id', $user->id)->where('kind', 'backup_code')->whereNotNull('expires_at')->count());
        $this->assertDatabaseHas('login_events', ['user_id' => $user->id, 'outcome' => 'mfa.email_enrolled']);
        $this->assertDatabaseHas('login_events', ['user_id' => $user->id, 'outcome' => 'mfa.backup_issued']);

        $page = $this->get('/security/backup-codes')->assertOk()->viewData('page');
        $this->assertCount(10, $page['props']['codes']);
        $this->post('/security/backup-codes', ['acknowledged' => 1])->assertRedirect(route('insights.dashboard'));
        $this->assertSame(10, Credential::where('user_id', $user->id)->where('kind', 'backup_code')->whereNull('expires_at')->count());
        $this->assertDatabaseHas('login_events', ['user_id' => $user->id, 'outcome' => 'mfa.backup_acknowledged']);

        $this->post('/logout');
        $this->signIn($user);
        $this->get('/dashboard')->assertRedirect(route('security.challenge'));
        $page = $this->get('/security/challenge')->assertOk()->viewData('page');
        $this->assertSame('challenge', $page['props']['stage']);
        $this->assertSame('email', $page['props']['method']);
        $this->assertSame($user->email, $page['props']['email']['address']);
        Mail::assertSent(MfaCodeMail::class, 2);
        $secondCode = $this->lastEmailCode();

        $this->post('/security/challenge/email-code', ['code' => $secondCode])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('insights.dashboard'));
        $this->assertSame(1, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.email_accepted')->count());
        $this->assertSame(2, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.email_issued')->count());
        $this->assertSame(10, Credential::where('user_id', $user->id)->where('kind', 'backup_code')->whereNull('expires_at')->count());
    }
}
