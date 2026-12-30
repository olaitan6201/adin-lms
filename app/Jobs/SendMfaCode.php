<?php

namespace App\Jobs;

use App\Enums\AuthenticationOutcome;
use App\Enums\MfaMethod;
use App\Mail\MfaCodeMail;
use App\Models\Credential;
use App\Models\User;
use App\Services\Security\AuthEvents;
use App\Services\Security\EmailOtpEnrollment;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Generates and mails one sign-in code. The queued payload carries only the account id, so the
 * plaintext code never enters the queue, logs or audit trail; it is created inside handle().
 */
class SendMfaCode implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $userId) {}

    public function handle(EmailOtpEnrollment $enrollment): void
    {
        $user = User::find($this->userId);
        if (! $user || $user->mfa_method === MfaMethod::Authenticator) {
            return;
        }
        if (Credential::where('user_id', $user->id)->where('kind', 'totp')->exists()) {
            return;
        }

        $issued = $enrollment->issue($user);
        AuthEvents::record($user, AuthenticationOutcome::EmailCodeIssued);
        Mail::to($user->email)->send(new MfaCodeMail($issued['code'], $issued['expires_at']));
    }
}
