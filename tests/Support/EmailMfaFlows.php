<?php

namespace Tests\Support;

use App\Enums\MfaMethod;
use App\Mail\MfaCodeMail;
use App\Models\User;
use App\Services\Security\BackupCodes;
use App\Services\Security\EmailOtpEnrollment;
use App\Services\Security\TotpEnrollment;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;

trait EmailMfaFlows
{
    private function chooseEmail(): void
    {
        $this->post('/security/challenge/method', ['method' => 'email'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.challenge'));
    }

    private function lastEmailCode(): string
    {
        $mailable = Mail::sent(MfaCodeMail::class)->last();
        $this->assertInstanceOf(MfaCodeMail::class, $mailable);

        return $mailable->code;
    }

    /** @return list<string> */
    private function lockEmail(User $user): array
    {
        $email = app(EmailOtpEnrollment::class);
        $issued = $email->issue($user);
        $this->assertNotNull($email->verifyOutcome($user, $issued['code']));
        $backups = app(BackupCodes::class);
        $codes = $backups->issuePending($user)['codes'];
        $this->assertTrue($backups->activatePending($user));
        $this->assertSame(MfaMethod::Email, $user->fresh()->mfa_method);

        return $codes;
    }

    /** @return list<string> */
    private function lockAuthenticator(User $user): array
    {
        $totp = app(TotpEnrollment::class);
        $secret = $totp->issue($user);
        $past = app(Google2FA::class)->oathTotp($secret, intdiv(now()->timestamp, 30) - 1);
        $this->assertTrue($totp->verify($user, $past));
        $backups = app(BackupCodes::class);
        $codes = $backups->issuePending($user)['codes'];
        $this->assertTrue($backups->activatePending($user));
        $this->assertSame(MfaMethod::Authenticator, $user->fresh()->mfa_method);

        return $codes;
    }
}
