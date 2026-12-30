<?php

namespace Tests\Feature;

use App\Enums\MfaMethod;
use App\Mail\MfaCodeMail;
use App\Models\Credential;
use App\Models\User;
use App\Services\Security\TotpEnrollment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\AuthenticatorFlows;
use Tests\Support\EmailMfaFlows;
use Tests\TestCase;

final class MfaMethodChoiceTest extends TestCase
{
    use AuthenticatorFlows, EmailMfaFlows, RefreshDatabase;

    public function test_choosing_authenticator_sets_pending_method_and_first_totp_locks_it(): void
    {
        $this->freezeSecond();
        $user = $this->privilegedUser();
        $this->signIn($user);
        $this->submitMethod('authenticator');
        $this->assertSame('authenticator', $this->app['session']->get('security.mfa_pending_method'));
        $this->assertNull($user->fresh()->mfa_method);

        $page = $this->get('/security/challenge')->assertOk()->viewData('page');
        $this->assertSame('setup', $page['props']['stage']);
        $this->assertSame('authenticator', $page['props']['method']);
        $this->assertNull($page['props']['email']);
        $factor = Credential::where('user_id', $user->id)->where('kind', 'totp')->sole();
        $this->assertNotNull($factor->expires_at);
        $secret = $page['props']['setup']['secret'];

        $this->post('/security/challenge', ['code' => $this->code($secret)])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.backup-codes'));
        $this->assertSame(MfaMethod::Authenticator, $user->fresh()->mfa_method);
        $this->assertNull($factor->fresh()->expires_at);
        $this->assertNull($this->app['session']->get('security.mfa_pending_method'));
    }

    public function test_locked_authenticator_sign_in_keeps_the_authenticator_challenge(): void
    {
        $this->freezeSecond();
        $user = $this->privilegedUser();
        $this->signIn($user);
        $secret = $this->setupSecret();
        $this->confirmAndAcknowledge($secret);
        $this->post('/logout');
        $this->travel(60)->seconds();
        $this->signIn($user);

        $page = $this->get('/security/challenge')->assertOk()->viewData('page');
        $this->assertSame('challenge', $page['props']['stage']);
        $this->assertSame('authenticator', $page['props']['method']);
        $this->assertNull($page['props']['setup']);
        $this->assertNull($page['props']['email']);
        $this->post('/security/challenge', ['code' => $this->code($secret)])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('insights.dashboard'));
    }

    public function test_switching_pending_method_removes_the_previous_pending_factor(): void
    {
        $this->freezeSecond();
        Mail::fake();
        $user = $this->privilegedUser();
        $this->signIn($user);
        $this->submitMethod('authenticator');
        $this->assertSame('setup', $this->get('/security/challenge')->viewData('page')['props']['stage']);
        $this->assertSame(1, Credential::where('user_id', $user->id)->where('kind', 'totp')->count());
        $this->assertSame(0, Credential::where('user_id', $user->id)->where('kind', 'email_code')->count());

        $this->chooseEmail();
        $this->assertSame(0, Credential::where('user_id', $user->id)->where('kind', 'totp')->count());
        $this->assertSame(1, Credential::where('user_id', $user->id)->where('kind', 'email_code')->count());
        Mail::assertSent(MfaCodeMail::class, 1);
        $page = $this->get('/security/challenge')->assertOk()->viewData('page');
        $this->assertSame('setup', $page['props']['stage']);
        $this->assertSame('email', $page['props']['method']);

        $this->submitMethod('authenticator');
        $this->assertSame(0, Credential::where('user_id', $user->id)->where('kind', 'email_code')->count());
        $factor = Credential::where('user_id', $user->id)->where('kind', 'totp')->sole();
        $this->assertNotNull($factor->expires_at);
        $this->assertSame('authenticator', $this->app['session']->get('security.mfa_pending_method'));
        Mail::assertSent(MfaCodeMail::class, 1);
        $page = $this->get('/security/challenge')->assertOk()->viewData('page');
        $this->assertSame('authenticator', $page['props']['method']);
        $this->assertNull($page['props']['email']);
    }

    public function test_email_choice_is_refused_while_an_active_authenticator_exists_without_a_locked_method(): void
    {
        $this->freezeSecond();
        Mail::fake();
        $user = $this->privilegedUser();
        $totp = app(TotpEnrollment::class);
        $secret = $totp->issue($user);
        $past = app(Google2FA::class)->oathTotp($secret, intdiv(now()->timestamp, 30) - 1);
        $this->assertTrue($totp->verify($user, $past));
        User::whereKey($user->id)->update(['mfa_method' => null]);
        $user->refresh();
        $this->assertNull($user->mfa_method);
        $this->assertTrue($totp->isActive($user));
        $this->signIn($user);

        $this->post('/security/challenge/method', ['method' => 'email'])->assertForbidden();
        $this->assertDatabaseMissing('credentials', ['user_id' => $user->id, 'kind' => 'email_code']);
        $this->assertNull($user->fresh()->mfa_method);
        $this->assertNull($this->app['session']->get('security.mfa_pending_method'));
        Mail::assertNotSent(MfaCodeMail::class);
    }
}
