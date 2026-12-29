<?php

namespace App\Mail;

use App\Models\Invitation;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class StaffInvitation extends Mailable
{
    public function __construct(public readonly Invitation $invitation, public readonly string $acceptUrl) {}

    public function envelope(): Envelope
    {
        $role = ucfirst(str_replace('_', ' ', $this->invitation->role->value));

        return new Envelope(subject: "Your {$role} invitation to ".config('app.name'));
    }

    public function content(): Content
    {
        return new Content(html: 'mail.staff-invitation', text: 'mail.text.staff-invitation', with: [
            'fullName' => $this->invitation->full_name,
            'role' => ucfirst(str_replace('_', ' ', $this->invitation->role->value)),
            'acceptUrl' => $this->acceptUrl,
            'expires' => $this->invitation->expires_at->timezone(config('app.timezone'))->format('j F Y'),
        ]);
    }
}
