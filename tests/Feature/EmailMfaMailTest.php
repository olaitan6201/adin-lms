<?php

namespace Tests\Feature;

use App\Jobs\SendMfaCode;
use App\Mail\MfaCodeMail;
use App\Models\Credential;
use App\Models\LoginEvent;
use App\Models\SystemConfiguration;
use App\Models\User;
use App\Services\Security\EmailOtpEnrollment;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Support\AuthenticatorFlows;
use Tests\Support\EmailMfaFlows;
use Tests\TestCase;

final class EmailMfaMailTest extends TestCase
{
    use AuthenticatorFlows, EmailMfaFlows, RefreshDatabase;

    public function test_issued_code_is_six_digits_expires_in_ten_minutes_and_is_stored_only_as_a_keyed_hmac(): void
    {
        $this->freezeSecond();
        Mail::fake();
        Log::spy();
        $user = $this->privilegedUser();
        $this->signIn($user);
        $this->chooseEmail();
        $code = $this->lastEmailCode();
        $this->assertMatchesRegularExpression('/\A[0-9]{6}\z/', $code);

        $credential = Credential::where('user_id', $user->id)->where('kind', 'email_code')->sole();
        $mac = hash_hmac('sha256', $user->id.':'.$credential->id.':'.$code, (string) config('app.key'));
        $this->assertSame($mac, $credential->protected_value);
        $this->assertNotSame($code, $credential->protected_value);
        $this->assertSame(hash('sha256', $mac), $credential->lookup_digest);
        $this->assertTrue($credential->expires_at->equalTo(now()->addMinutes(EmailOtpEnrollment::TTL_MINUTES)));
        $this->assertStringNotContainsString($code, LoginEvent::where('user_id', $user->id)->get()->toJson());
        foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'] as $level) {
            Log::shouldNotHaveReceived($level);
        }
    }

    public function test_send_mfa_code_job_is_encrypted_queued_and_carries_only_the_account_id(): void
    {
        $this->freezeSecond();
        Queue::fake();
        Mail::fake();
        $user = $this->privilegedUser();
        $this->signIn($user);
        $this->chooseEmail();
        $this->assertSame(0, Credential::where('user_id', $user->id)->where('kind', 'email_code')->count());
        Mail::assertNothingSent();

        $captured = null;
        Queue::assertPushed(SendMfaCode::class, function (SendMfaCode $job) use ($user, &$captured): bool {
            $captured = $job;

            return $job->userId === $user->id;
        });
        $this->assertInstanceOf(SendMfaCode::class, $captured);
        $this->assertInstanceOf(ShouldQueue::class, $captured);
        $this->assertInstanceOf(ShouldBeEncrypted::class, $captured);
        $this->assertStringContainsString($user->id, serialize($captured));

        $captured->handle(app(EmailOtpEnrollment::class));
        $code = $this->lastEmailCode();
        $this->assertMatchesRegularExpression('/\A[0-9]{6}\z/', $code);
        $this->assertStringNotContainsString($code, serialize($captured));
        foreach (get_object_vars($captured) as $value) {
            $this->assertStringNotContainsString($code, json_encode($value, JSON_THROW_ON_ERROR));
        }
        $this->assertSame(1, Credential::where('user_id', $user->id)->where('kind', 'email_code')->count());
        $this->assertDatabaseHas('login_events', ['user_id' => $user->id, 'outcome' => 'mfa.email_issued']);
        Mail::assertSent(MfaCodeMail::class, 1);
    }

    public function test_email_code_mail_renders_the_shared_institutional_layout_as_html_and_text(): void
    {
        $this->freezeSecond();
        Mail::fake();
        config(['branding.palette' => 'navy', 'branding.portal' => 'Adin LMS']);
        $actor = User::factory()->create();
        SystemConfiguration::forceCreate([
            'key' => 'branding.identity',
            'value' => ['institution' => 'North East College'],
            'updated_by' => $actor->id,
        ]);
        $user = $this->privilegedUser();
        $this->signIn($user);
        $this->chooseEmail();
        $mail = Mail::sent(MfaCodeMail::class)->last();
        $this->assertInstanceOf(MfaCodeMail::class, $mail);
        $this->assertSame('Your sign-in code', $mail->envelope()->subject);
        $content = $mail->content();
        $this->assertSame('mail.mfa-code', $content->html);
        $this->assertSame('mail.text.mfa-code', $content->text);

        $html = $mail->render();
        $this->assertStringContainsString('North East College', $html);
        $this->assertStringContainsString('Learning portal', $html);
        $this->assertStringContainsString('#19385B', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringContainsString('Automated message; do not reply.', $html);
        $this->assertStringContainsString($mail->code, $html);
        $this->assertStringContainsString('This code expires in 10 minutes', $html);
        $text = view($content->text, $content->with)->render();
        $this->assertStringContainsString($mail->code, $text);
        $this->assertStringContainsString('This code expires in 10 minutes', $text);
        $this->assertStringContainsString('North East College · Learning portal', $text);
        $this->assertStringContainsString('Automated message; do not reply.', $text);
        $this->assertStringNotContainsString('<', $text);
        $this->assertStringNotContainsString('&amp;', $text);
    }
}
