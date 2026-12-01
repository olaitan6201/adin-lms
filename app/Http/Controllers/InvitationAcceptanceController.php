<?php

namespace App\Http\Controllers;

use App\Enums\InvitationStatus;
use App\Models\Invitation;
use App\Services\Identity\AccountInvitation;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InvitationAcceptanceController extends Controller
{
    public function show(Request $request, Invitation $invitation): Response
    {
        if ($invitation->status !== InvitationStatus::Pending || $invitation->expires_at->isPast()) {
            return Inertia::render('Auth/AcceptInvitation', ['invalid' => true]);
        }

        return Inertia::render('Auth/AcceptInvitation', [
            'invalid' => false,
            'full_name' => $invitation->full_name,
            'email' => $invitation->email,
            'role' => ucfirst(str_replace('_', ' ', $invitation->role->value)),
            'accept_href' => $request->getRequestUri(),
        ]);
    }

    public function accept(Request $request, Invitation $invitation, AccountInvitation $service): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['bail', 'required', 'string', 'confirmed', Password::min(12)],
        ]);

        try {
            $service->accept($invitation, $data['password']);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['password' => $error->getMessage()]);
        }

        return to_route('login')->with('invitation_accepted', true);
    }
}
