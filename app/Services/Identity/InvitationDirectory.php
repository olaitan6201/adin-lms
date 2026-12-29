<?php

namespace App\Services\Identity;

use App\Enums\InvitationStatus;
use App\Models\Invitation;

final class InvitationDirectory
{
    /**
     * Pending invitations, including expired ones still awaiting reissue.
     *
     * @return list<array{id: string, email: string, full_name: string, role: string, status: string, expires_at: string, resend_href: string}>
     */
    public function pending(string $term = ''): array
    {
        return Invitation::query()
            ->where('status', InvitationStatus::Pending)
            ->when($term !== '', function ($query) use ($term): void {
                $query->where(function ($matching) use ($term): void {
                    $matching->whereLike('email', "%{$term}%")
                        ->orWhereLike('full_name', "%{$term}%");
                });
            })
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Invitation $invitation): array => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'full_name' => $invitation->full_name,
                'role' => $invitation->role->value,
                'status' => $invitation->expires_at->isPast() ? 'expired' : 'pending',
                'expires_at' => $invitation->expires_at->toIso8601String(),
                'resend_href' => route('accounts.invitations.resend', $invitation, false),
            ])
            ->values()
            ->all();
    }
}
