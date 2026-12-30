<?php

namespace Tests\Feature;

use App\Enums\MfaMethod;
use App\Models\Credential;
use App\Models\LoginEvent;
use App\Services\Security\EmailOtpEnrollment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\AuthenticatorFlows;
use Tests\Support\EmailMfaFlows;
use Tests\TestCase;

final class EmailMfaVerificationRulesTest extends TestCase
{
    use AuthenticatorFlows, EmailMfaFlows, RefreshDatabase;

    public function test_malformed_non_six_digit_and_wrong_codes_are_rejected_with_code_errors(): void
    {
        $this->freezeSecond();
        Mail::fake();
        $user = $this->privilegedUser();
        $this->signIn($user);
        $this->chooseEmail();
        $code = $this->lastEmailCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        foreach (['abcdef', '12345', $wrong] as $attempt) {
            $this->post('/security/challenge/email-code', ['code' => $attempt])
                ->assertSessionHasErrors(['code' => 'Enter the code we emailed to you.']);
        }
        $this->assertSame(3, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.email_failed')->count());
        $this->assertNull($user->fresh()->mfa_method);
        $this->assertSame(1, Credential::where('user_id', $user->id)->where('kind', 'email_code')->count());
        $this->assertSame('email', $this->app['session']->get('security.mfa_pending_method'));
    }

    public function test_expired_email_code_is_rejected_and_cannot_enroll_the_account(): void
    {
        $this->freezeSecond();
        Mail::fake();
        $user = $this->privilegedUser();
        $this->signIn($user);
        $this->chooseEmail();
        $code = $this->lastEmailCode();
        $this->travel(11)->minutes();

        $this->post('/security/challenge/email-code', ['code' => $code])
            ->assertSessionHasErrors(['code' => 'Enter the code we emailed to you.']);
        $this->assertNull($user->fresh()->mfa_method);
        $this->assertDatabaseHas('login_events', ['user_id' => $user->id, 'outcome' => 'mfa.email_failed']);
        $this->assertDatabaseMissing('login_events', ['user_id' => $user->id, 'outcome' => 'mfa.email_enrolled']);
        $this->assertNull(app(EmailOtpEnrollment::class)->active($user));
    }

    public function test_accepted_code_is_single_use_and_records_email_accepted_for_a_locked_account(): void
    {
        $this->freezeSecond();
        Mail::fake();
        $user = $this->privilegedUser();
        $this->lockEmail($user);
        $enrolledBefore = LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.email_enrolled')->count();
        $this->signIn($user);
        $issued = app(EmailOtpEnrollment::class)->issue($user);

        $this->post('/security/challenge/email-code', ['code' => $issued['code']])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('insights.dashboard'));
        $this->assertSame(MfaMethod::Email, $user->fresh()->mfa_method);
        $this->assertSame(1, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.email_accepted')->count());
        $this->assertSame($enrolledBefore, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.email_enrolled')->count());
        $this->assertSame(0, Credential::where('user_id', $user->id)->where('kind', 'email_code')->count());

        $this->post('/security/challenge/email-code', ['code' => $issued['code']])
            ->assertSessionHasErrors('code');
        $this->assertSame(1, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.email_accepted')->count());
        $this->assertSame(1, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.email_failed')->count());
        $this->assertSame(10, Credential::where('user_id', $user->id)->where('kind', 'backup_code')->whereNull('expires_at')->count());
    }
}
