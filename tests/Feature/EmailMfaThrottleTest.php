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

final class EmailMfaThrottleTest extends TestCase
{
    use AuthenticatorFlows, EmailMfaFlows, RefreshDatabase;

    public function test_challenge_display_and_resend_respect_the_active_code_and_sixty_second_cooldown(): void
    {
        $this->freezeSecond();
        Mail::fake();
        $user = $this->privilegedUser();
        $this->signIn($user);
        $this->chooseEmail();
        Mail::assertSent(MfaCodeMail::class, 1);
        $firstId = Credential::where('user_id', $user->id)->where('kind', 'email_code')->sole()->id;

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $page = $this->get('/security/challenge')->assertOk()->viewData('page');
            $this->assertTrue($page['props']['email']['sent']);
            $this->assertSame(60, $page['props']['email']['resend_available_in']);
        }
        Mail::assertSent(MfaCodeMail::class, 1);

        $this->post('/security/challenge/email-code/send')
            ->assertSessionHasErrors(['email_code' => 'Please wait 60 seconds before requesting another code.']);
        Mail::assertSent(MfaCodeMail::class, 1);

        $this->travel(30)->seconds();
        $this->post('/security/challenge/email-code/send')
            ->assertSessionHasErrors(['email_code' => 'Please wait 30 seconds before requesting another code.']);
        $this->get('/security/challenge')->assertOk();
        Mail::assertSent(MfaCodeMail::class, 1);

        $this->travel(31)->seconds();
        $page = $this->get('/security/challenge')->assertOk()->viewData('page');
        $this->assertTrue($page['props']['email']['sent']);
        Mail::assertSent(MfaCodeMail::class, 1);
        $this->post('/security/challenge/email-code/send')
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.challenge'));
        Mail::assertSent(MfaCodeMail::class, 2);
        $replacementId = Credential::where('user_id', $user->id)->where('kind', 'email_code')->sole()->id;
        $this->assertNotSame($firstId, $replacementId);

        $page = $this->get('/security/challenge')->assertOk()->viewData('page');
        $this->assertSame(60, $page['props']['email']['resend_available_in']);
        Mail::assertSent(MfaCodeMail::class, 2);
    }

    public function test_flood_ceiling_refuses_more_than_ten_codes_an_hour_and_verification_clears_limits(): void
    {
        $this->freezeSecond();
        Mail::fake();
        $user = $this->privilegedUser();
        $this->signIn($user);
        $this->chooseEmail();

        for ($attempt = 1; $attempt < 10; $attempt++) {
            $this->travel(61)->seconds();
            $this->post('/security/challenge/email-code/send')
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('security.challenge'));
        }
        Mail::assertSent(MfaCodeMail::class, 10);
        $this->assertSame(10, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.email_issued')->count());

        $this->travel(61)->seconds();
        $response = $this->post('/security/challenge/email-code/send');
        $response->assertSessionHasErrors('email_code');
        $message = (string) session('errors')->getBag('default')->first('email_code');
        $this->assertStringContainsString('Please wait', $message);
        $this->assertStringContainsString('seconds before requesting another code.', $message);
        $this->assertSame(10, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.email_issued')->count());
        Mail::assertSent(MfaCodeMail::class, 10);

        $code = $this->lastEmailCode();
        $this->post('/security/challenge/email-code', ['code' => $code])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.backup-codes'));
        $this->assertSame(MfaMethod::Email, $user->fresh()->mfa_method);
        $this->assertSame(0, app(EmailOtpEnrollment::class)->resendAvailableIn($user));

        $this->post('/security/challenge/email-code/send')
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.challenge'));
        Mail::assertSent(MfaCodeMail::class, 11);
        $this->assertSame(11, LoginEvent::where('user_id', $user->id)->where('outcome', 'mfa.email_issued')->count());
    }
}
