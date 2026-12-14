<?php

namespace App\Services\Portal;

use App\Enums\RoleCode;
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
 * Reading it is still worth doing, because the view answers in a vocabulary the registers do not share. A portal
 * role is institutional wording, so `portal.role_codes` carries this installation's reading of it, and a role the
 * portal names that no row translates is reported as the gap rather than guessed at. Both vocabularies are kept
 * on the handed-over line, so an officer sees the coarser reading before accepting it. An advisorship is the one
 * word that is not a role at all: it is a list of units, and {@see PortalAdviserHandover} reads it that way.
 * A role nobody translated and a staff member with no account here are each reported as the specific gap.
 */
final class PortalAuthorityWriter
{
    /** Where this installation records its reading of the portal's role wording. */
    private const string TRANSLATION = 'portal.role_codes';

    public function __construct(
        private readonly PortalGrantScope $scopes,
        private readonly PortalAdviserHandover $advisers,
    ) {}

    public function write(PortalHydrationRun $run, PortalViewFeed $feed): void
    {
        $units = $this->advisers->units();

        $feed->walk($run, 'staff_role_assignments', function (PortalHydrationRun $run, PortalRow $row) use ($feed, $units): void {
            $this->claim($run, $feed, $row, $units);
        });
    }

    /**
     * One assignment read as the claim it is: an advisorship becomes one handover per unit the programme
     * carries, and anything else becomes the single grant its role and place name.
     *
     * @param  array<string, list<string>>  $units
     */
    private function claim(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row, array $units): void
    {
        if (strtolower($row->required('role_code')) === PortalAdviserHandover::WORD) {
            $this->advise($run, $feed, $row, $units);

            return;
        }

        $role = $this->role($run, $row);
        if ($role === null) {
            return;
        }

        $account = $this->account($run, $row);
        $scope = $account === null ? null : $this->scopes->key($run, $feed, $row, $role);
        if ($account === null || $scope === null) {
            return;
        }

        $run->refuse($this->handover($row, $role, $account, $scope));
    }

    /**
     * An advisorship reaches the units it covers through the person it was given to, so an unregistered member
     * of staff has nowhere for any of them to land and is reported once.
     *
     * @param  array<string, list<string>>  $units
     */
    private function advise(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row, array $units): void
    {
        $account = $this->account($run, $row);
        if ($account === null) {
            return;
        }

        $this->advisers->hand($run, $feed, $row, $account, $units);
    }

    /**
     * The claim as the portal wrote it, the claim as these registers hold it, and the command that places it.
     * Both wordings are kept because a line that shows only the grant lets an officer accept a wider authority
     * than the roster claimed without ever seeing that the two halves were moved.
     */
    private function handover(PortalRow $row, RoleCode $role, string $account, string $scope): string
    {
        return $row->label().': the portal gives '.$this->stated($row).$this->held($row, $role)
            .' to the account '.$account.' holding '.$row->required('staff_code')
            .'. Grant it with authority:grant '.$account.' '.$role->value.' '.$scope
            .' when an officer accepts the assignment.';
    }

    /** The assignment in the portal's words, including the place it names. */
    private function stated(PortalRow $row): string
    {
        $code = $row->optional('scope_code');

        return $row->required('role_code').($code === null
            ? ' '.strtolower($row->required('scope_kind')).'-wide'
            : ' over '.strtolower($row->required('scope_kind')).' '.$code);
    }

    /**
     * The register's words for the same claim, said only when they differ from the portal's: a role read through
     * `portal.role_codes`, which is the only way one portal word becomes a wider authority than it claimed.
     */
    private function held(PortalRow $row, RoleCode $role): string
    {
        if ($role->value === strtolower($row->required('role_code'))) {
            return '';
        }

        $shape = $role->scope()->value === 'institution' ? 'institution-wide' : 'over a '.$role->scope()->value;

        return ' (these registers call it '.$role->value.' '.$shape.')';
    }

    /**
     * The role as this installation names it. The catalogue is a closed enum, so a portal word with no case here
     * has no nearest case to be mapped onto: the reading is recorded once per role in `portal.role_codes`, and a
     * word neither the catalogue nor that table carries is reported as the gap rather than guessed at.
     */
    private function role(PortalHydrationRun $run, PortalRow $row): ?RoleCode
    {
        $published = strtolower($row->required('role_code'));
        $named = (string) (((array) config(self::TRANSLATION))[$published] ?? $published);
        $code = RoleCode::tryFrom($named);
        if ($code !== null) {
            return $code;
        }

        $gap = $named === $published
            ? 'the portal calls it '.$published.', which is not a role these registers hold. Add '
                .$published." => '<role>' to ".self::TRANSLATION.' once an officer says which role it is.'
            : self::TRANSLATION.' reads '.$published.' as '.$named.', which is not a role these registers hold.';

        $run->refuse($row->label().': '.$gap);

        return null;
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
}
