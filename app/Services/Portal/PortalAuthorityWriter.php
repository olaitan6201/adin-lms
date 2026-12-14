<?php

namespace App\Services\Portal;

use App\Enums\RoleCode;
use App\Enums\ScopeType;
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
 * Reading it is still worth doing, because the view answers in vocabularies the registers do not share. A portal
 * role is institutional wording, so `portal.role_codes` carries this installation's reading of it, and the
 * portal scopes an advisorship to a programme, which is not one of the four places a grant can land. Both are
 * carried over rather than dropped, and the reported line keeps the portal's own words beside the register's, so
 * an officer sees the coarser reading before accepting it. A role nobody translated, a place these scopes cannot
 * name and a staff member with no account here are each reported as the specific gap.
 */
final class PortalAuthorityWriter
{
    /** The portal's word for an academic programme, which no scope these registers grant over is. */
    private const string PROGRAMME = 'programme';

    /** Where this installation records its reading of the portal's role wording. */
    private const string TRANSLATION = 'portal.role_codes';

    public function write(PortalHydrationRun $run, PortalViewFeed $feed): void
    {
        $feed->walk($run, 'staff_role_assignments', function (PortalHydrationRun $run, PortalRow $row) use ($feed): void {
            $this->claim($run, $feed, $row);
        });
    }

    private function claim(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row): void
    {
        $role = $this->role($run, $row);
        if ($role === null) {
            return;
        }

        $account = $this->account($run, $row);
        $scope = $this->scope($run, $feed, $row, $role);
        if ($account === null || $scope === null) {
            return;
        }

        $run->refuse($this->handover($row, $role, $account, $scope));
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
     * `portal.role_codes`, or a programme carried to the department that owns it.
     */
    private function held(PortalRow $row, RoleCode $role): string
    {
        $renamed = $role->value !== strtolower($row->required('role_code'));
        $narrowed = strtolower($row->required('scope_kind')) === self::PROGRAMME;
        if (! $renamed && ! $narrowed) {
            return '';
        }

        $shape = $role->scope() === ScopeType::Institution ? 'institution-wide' : 'over a '.$role->scope()->value;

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

    /**
     * The canonical scope key a grant would carry, resolved through the place the portal named and the shape
     * {@see ChangeRoleGrant} reads it in. Each half can fail on its own: a word with no scope at all, a faculty
     * or department claim that names no record, an institution-wide grant that carries a code it does not need.
     * A programme is the one place that has no scope of its own, so it is carried to the department that owns it.
     */
    private function scope(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row, RoleCode $role): ?string
    {
        $kind = strtolower($row->required('scope_kind'));
        $code = $row->optional('scope_code');
        $type = ScopeType::tryFrom($kind);

        if ($type === null) {
            return $kind === self::PROGRAMME
                ? $this->narrowed($run, $row, $role, $code)
                : $this->unscoped($run, $row, $kind, $code);
        }

        if ($code === null && $type !== ScopeType::Institution) {
            return $this->nameless($run, $row, $type);
        }

        if ($code === null) {
            return $this->fit($run, $row, $role, $type, null);
        }

        $id = $this->place($run, $feed, $row, $type, $code);

        return $id === null ? null : $this->fit($run, $row, $role, $type, $id);
    }

    /**
     * A claim the portal scopes to a programme, carried to the department that owns it. The owner's ruling for
     * this installation: the owning department is where an advisorship lands, since no scope a grant can name is
     * a programme. The department is wider than the one programme, and the handover line says it moved.
     */
    private function narrowed(PortalHydrationRun $run, PortalRow $row, RoleCode $role, ?string $code): ?string
    {
        if ($code === null) {
            $run->refuse($row->label().': the portal scopes it to a programme without naming one.');

            return null;
        }

        $department = $this->owner($run, $code)
            ?? DB::table('programmes')->where('code', $code)->value('department_id');
        if ($department === null) {
            $run->refuse($row->label().': the portal scopes it to programme '.$code
                .', and no programme of that code here names a department to narrow it into.');

            return null;
        }

        return $this->fit($run, $row, $role, ScopeType::Department, (string) $department);
    }

    /**
     * The department this run placed for the programme, which is how a preview of a register that does not hold
     * the programme yet still learns where an advisorship would land. Read by the portal's code rather than by a
     * placeholder id, so a preview never sends an id its own columns would reject.
     */
    private function owner(PortalHydrationRun $run, string $code): ?string
    {
        $placed = $run->written('programmes', ['code' => $code])['department_id'] ?? null;

        return $placed === null ? null : (string) $placed;
    }

    /**
     * The key in the shape a grant for this role takes. A role is granted over exactly one kind of place, and a
     * claim naming another is reported rather than carried to a neighbour: the feed would be choosing the
     * breadth of the authority, and the desk would reject the command this line hands over anyway.
     */
    private function fit(PortalHydrationRun $run, PortalRow $row, RoleCode $role, ScopeType $place, ?string $id): ?string
    {
        $type = $role->scope();
        if ($type !== $place) {
            $run->refuse($row->label().': the portal scopes it over a '.$place->value.', and a '
                .$role->value.' is granted over a '.$type->value.'.');

            return null;
        }

        return $id === null ? $type->key() : $type->key($id);
    }

    private function unscoped(PortalHydrationRun $run, PortalRow $row, string $kind, ?string $code): ?string
    {
        $run->refuse($row->label().': the portal scopes it to '.$kind.' '.($code ?? 'nothing')
            .', which is not a place these registers grant over.');

        return null;
    }

    private function nameless(PortalHydrationRun $run, PortalRow $row, ScopeType $type): ?string
    {
        $run->refuse($row->label().': the portal scopes it to a '.$type->value.' without naming one'
            .', which a grant over a record needs.');

        return null;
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
