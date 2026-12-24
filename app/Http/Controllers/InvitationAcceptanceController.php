<?php

namespace App\Http\Controllers;

use App\Enums\InvitationStatus;
use App\Models\Invitation;
use App\Services\Identity\AccountInvitation;
use App\Services\Security\BruteForceGate;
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

    public function accept(Request $request, Invitation $invitation, AccountInvitation $service, BruteForceGate $attempts): RedirectResponse
    {
        // The invitation is the credential here, so the tight allowance belongs to the link and the loose one to the
        // address closing it: a person guessing at one link cannot weary the rest, and a whole cohort accepting from
        // one lab still has an address ceiling to hold a flood rather than a shared allowance nobody can explain.
        $doors = BruteForceGate::doors('invitation:'.$invitation->id, (string) $request->ip());
        $attempts->ensureFree('password', 'acceptance', ...$doors);

        $data = $request->validate([
            'password' => ['bail', 'required', 'string', 'confirmed', Password::min(12)],
        ]);

        try {
            $service->accept($invitation, $data['password']);
        } catch (DomainException $error) {
            $attempts->strike(...$doors);

            throw ValidationException::withMessages(['password' => $error->getMessage()]);
        }

        $attempts->clear(...$doors);

        return to_route('login')->with('invitation_accepted', true);
    }
}
