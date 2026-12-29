<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class CommunityNoticeMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'New LMS notification');
    }

    public function content(): Content
    {
        return new Content(html: 'mail.community-notice', text: 'mail.text.community-notice', with: [
            'inboxUrl' => route('community.inbox'),
        ]);
    }
}
