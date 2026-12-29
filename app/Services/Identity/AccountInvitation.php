<?php

namespace App\Services\Identity;

use App\Enums\AccountStatus;
use App\Enums\InvitationStatus;
use App\Enums\PermissionCode;
use App\Enums\RoleCode;
use App\Enums\ScopeType;
use App\Jobs\SendStaffInvitation;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Invitation;
use App\Models\Offering;
use App\Models\User;
use App\Services\Authority\ChangeRoleGrant;
use App\Services\Authority\ScopedAuthority;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AccountInvitation
{
    public function __construct(
        private readonly ScopedAuthority $authority,
        private readonly AccountLookup $lookup,
        private readonly ChangeRoleGrant $changes,
    ) {}

    public function invite(string $actorId, string $email, string $name, RoleCode $role, string $reference): Invitation
    {
        $invitation = DB::transaction(function () use ($actorId, $email, $name, $role, $reference): Invitation {
            $actor = User::lockForUpdate()->find($actorId);
            $this->authorize($actor);
            $normalized = User::canonicalEmail($email);
            if ($this->lookup->emailQuery($normalized)->exists()) {
                throw new DomainException('An account already uses this email.');
            }
            $waiting = Invitation::where('status', InvitationStatus::Pending)
                ->where('email', $normalized)
                ->where('expires_at', '>', now())
                ->exists();
            if ($waiting) {
                throw new DomainException('An invitation for this email is already awaiting acceptance.');
            }

            $invitation = Invitation::create([
                'email' => $normalized,
                'full_name' => $name,
                'role' => $role,
                'scope_key' => $this->resolveScope($role->scope(), $reference),
                'invited_by' => $actorId,
                'expires_at' => now()->addDays(7),
            ]);
            $this->record($actorId, $invitation, 'account.invited', ['role' => $role->value, 'scope' => $invitation->scope_key]);

            return $invitation;
        });
        SendStaffInvitation::dispatch($invitation->id);

        return $invitation;
    }

    public function reissue(string $actorId, Invitation $invitation): Invitation
    {
        $replacement = DB::transaction(function () use ($actorId, $invitation): Invitation {
            $actor = User::lockForUpdate()->find($actorId);
            $this->authorize($actor);
            $current = Invitation::whereKey($invitation->id)->lockForUpdate()->first();
            if (! $current || $current->status !== InvitationStatus::Pending) {
                $message = $current?->status === InvitationStatus::Accepted
                    ? 'This invitation was already accepted. The recipient can sign in directly.'
                    : 'Only a pending or expired invitation can be resent.';
                throw new DomainException($message);
            }
            $normalized = User::canonicalEmail($current->email);
            if ($this->lookup->emailQuery($normalized)->exists()) {
                throw new DomainException('An account already uses this email. The recipient can sign in directly.');
            }
            $pending = Invitation::where('email', $current->email)
                ->where('status', InvitationStatus::Pending)
                ->lockForUpdate()
                ->get();
            $replacement = Invitation::create([
                'email' => $normalized,
                'full_name' => $current->full_name,
                'role' => $current->role,
                'scope_key' => $current->scope_key,
                'invited_by' => $actorId,
                'expires_at' => now()->addDays(7),
            ]);
            foreach ($pending as $old) {
                $old->status = InvitationStatus::Revoked;
                $old->save();
                $this->record($actorId, $old, 'account.invitation_revoked', ['replaced_by' => $replacement->id]);
            }
            $this->record($actorId, $replacement, 'account.invitation_reissued', [
                'role' => $replacement->role->value,
                'scope' => $replacement->scope_key,
                'previous_invitation_id' => $current->id,
            ]);

            return $replacement;
        }, 3);
        SendStaffInvitation::dispatch($replacement->id);

        return $replacement;
    }

    public function accept(Invitation $invitation, #[\SensitiveParameter] string $password): User
    {
        return DB::transaction(function () use ($invitation, $password): User {
            $invitation = Invitation::whereKey($invitation->id)->lockForUpdate()->first();
            if (! $invitation || ! $invitation->isValid()) {
                throw new DomainException('This invitation is no longer valid.');
            }
            if ($this->lookup->emailQuery($invitation->email)->exists()) {
                throw new DomainException('An account already uses this email.');
            }

            $user = User::create([
                'full_name' => $invitation->full_name,
                'email' => $invitation->email,
                'password_hash' => Hash::make($password),
            ]);
            $this->changes->apply($user->id, $invitation->role, $invitation->scope_key, false, $invitation->invited_by);
            $invitation->status = InvitationStatus::Accepted;
            $invitation->accepted_at = now();
            $invitation->save();
            $this->record($user->id, $invitation, 'account.invitation_accepted', ['role' => $invitation->role->value]);

            return $user->refresh();
        }, 3);
    }

    private function resolveScope(ScopeType $scope, string $reference): string
    {
        if ($scope === ScopeType::Institution) {
            return $scope->key();
        }
        $reference = trim($reference);
        if ($reference === '') {
            throw ValidationException::withMessages(['reference' => "Choose the {$scope->value} this role covers."]);
        }

        [$model, $column] = match ($scope) {
            ScopeType::Faculty => [Faculty::class, 'code'],
            ScopeType::Department => [Department::class, 'code'],
            ScopeType::Offering => [Offering::class, 'external_offering_id'],
            ScopeType::Institution => throw new DomainException('Institution roles take no scope reference.'),
        };
        $id = $model::where($column, $reference)->value('id');
        if (! $id) {
            throw ValidationException::withMessages(['reference' => "Unknown {$scope->value} reference."]);
        }

        return $scope->key($id);
    }

    private function authorize(?User $actor): void
    {
        if ($actor?->status !== AccountStatus::Active || ! $this->authority->institutionAllows($actor, PermissionCode::AccountsManage)) {
            throw new DomainException('An active institutional account administrator is required.');
        }
    }

    private function record(string $actor, Invitation $invitation, string $action, array $details = []): void
    {
        AuditLog::forceCreate([
            'actor_id' => $actor,
            'subject_key' => AuditLog::key($invitation->getTable(), $invitation->id),
            'action' => $action,
            'occurred_at' => now(),
            'details' => $details,
        ]);
    }
}
