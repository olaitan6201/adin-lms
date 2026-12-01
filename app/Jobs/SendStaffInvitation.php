<?php

namespace App\Jobs;

use App\Mail\StaffInvitation;
use App\Models\Invitation;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class SendStaffInvitation implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $invitationId) {}

    public function handle(): void
    {
        $invitation = Invitation::find($this->invitationId);
        if (! $invitation || ! $invitation->isValid()) {
            return;
        }

        $url = URL::temporarySignedRoute('invitations.accept', $invitation->expires_at, ['invitation' => $invitation->id]);
        Mail::to($invitation->email)->send(new StaffInvitation($invitation, $url));
    }
}
