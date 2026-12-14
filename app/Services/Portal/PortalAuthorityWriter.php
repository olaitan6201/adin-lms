<?php

namespace App\Services\Portal;

use App\Enums\RoleCode;
use App\Enums\ScopeType;
use App\Models\AccessScope;
use App\Services\Authority\ChangeRoleGrant;
use Illuminate\Support\Facades\DB;

/**
 * The authority an institutional roster says a member of staff holds, read as a claim rather than applied.
 *
 * The assignment view is the portal's account of who runs the institution: a role code, the staff member it was
 * given to, and the place it applies in. `role_grants` is the register it points at, and this pass never writes
 * one. Granting is the sharpest act available to an integration — {@see ChangeRoleGrant}
 * raises the account's authority version, ends every web session it holds and files the grant under whoever ran
 * it — so a read-only reconciliation has no business doing it, and a portal role that reaches a LMS account is a
 * decision an officer takes on the authority desk.
 *
 * Reading it is still worth doing, because the view answers in three vocabularies the registers do not share. A
 * role the local catalogue has no case for, a place these scopes cannot name, or a staff member with no account
 * here is reported as the specific gap rather than passed over, and an assignment that resolves all the way to
 * an account is reported as the command that would grant it.
 */
final class PortalAuthorityWriter
{
    public function write(PortalHydrationRun $run, PortalViewFeed $feed): void
    {
        $feed->walk($run, 'staff_role_assignments', function (PortalHydrationRun $run, PortalRow $row) use ($feed): void {
            $this->claim($run, $feed, $row);
        });
    }

    private function claim(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row): void
    {
        $role = $this->role($run, $row);
        $account = $this->account($run, $row);
        $scope = $this->scope($run, $feed, $row);
        if ($role === null || $account === null || $scope === null) {
            return;
        }

        $run->refuse($row->label().': the portal gives '.$role->value.' over '.$scope.' to the account '
            .$account.' holding '.$row->required('staff_code').'. Grant it with authority:grant '.$account.' '
            .$role->value.' '.$scope.' when an officer accepts the assignment.');
    }

    /**
     * The role as this installation names it. The catalogue is a closed enum, so a code the portal invented has
     * no nearest case to be mapped onto: the translation is a person's, recorded once per role.
     */
    private function role(PortalHydrationRun $run, PortalRow $row): ?RoleCode
    {
        $published = $row->required('role_code');
        $code = RoleCode::tryFrom(strtolower($published));
        if ($code === null) {
            $run->refuse($row->label().': the portal calls it '.$published
                .', which is not a role these registers hold.');
        }

        return $code;
    }

    /**
     * The account a staff assignment would have to land on. `role_grants.user_id` is not nullable, and a staff
     * number only reaches an account through the lecturer the people desk registers, so an unregistered member
     * of staff has no grant to be pending.
     */
    private function account(PortalHydrationRun $run, PortalRow $row): ?string
    {
        $number = $row->required('staff_code');
        $held = DB::table('lecturers')->where('staff_number', $number)->value('user_id');
        if ($held === null) {
            $run->refuse($row->label().': no lecturer here holds that staff number, and registering one belongs'
                .' to a person on the people desk.');
        }

        return $held === null ? null : (string) $held;
    }

    /**
     * The canonical scope key a grant would carry, in the shape {@see AccessScope} constrains it to.
     * The portal scopes an assignment to a programme, and no scope these registers allow is a programme, so the
     * row is reported rather than narrowed to a department the portal did not name.
     */
    private function scope(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row): ?string
    {
        $kind = strtolower($row->required('scope_kind'));
        $code = $row->optional('scope_code');
        $type = ScopeType::tryFrom($kind);
        if ($type === null) {
            $run->refuse($row->label().': the portal scopes it to '.$kind.' '.($code ?? 'nothing')
                .', which is not a place these registers grant over.');

            return null;
        }

        if ($code === null) {
            return $type->key();
        }

        $id = $this->place($run, $feed, $row, $type, $code);

        return $id === null ? null : $type->key($id);
    }

    private function place(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row, ScopeType $type, string $code): ?string
    {
        $table = match ($type) {
            ScopeType::Faculty => ['faculties', 'code'],
            ScopeType::Department => ['departments', 'code'],
            ScopeType::Offering => ['offerings', 'external_offering_id'],
            ScopeType::Institution => null,
        };
        if ($table === null) {
            $run->refuse($row->label().': the portal names a code for an institution-wide grant, which needs none.');

            return null;
        }

        return $feed->refer($run, $row, $table[0], [$table[1] => $code]);
    }
}
