<?php

namespace App\Mail;

use App\Services\Security\EmailOtpEnrollment;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class MfaCodeMail extends Mailable
{
    public function __construct(
        public readonly string $code,
        public readonly CarbonInterface $expiresAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your sign-in code');
    }

    public function content(): Content
    {
        return new Content(html: 'mail.mfa-code', text: 'mail.text.mfa-code', with: [
            'code' => $this->code,
            'expiresInMinutes' => EmailOtpEnrollment::ttlMinutes(),
            'expires' => $this->expiresAt->timezone(config('app.timezone'))->format('j F Y \a\t H:i T'),
        ]);
    }
}
