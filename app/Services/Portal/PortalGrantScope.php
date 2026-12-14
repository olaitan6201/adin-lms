<?php

namespace App\Services\Portal;

use App\Enums\RoleCode;
use App\Enums\ScopeType;

/**
 * The place a handed-over grant lands, in the shape the role it carries takes.
 *
 * A grant is placed over exactly one kind of place — an institution, a faculty, a department or an offering —
 * and a role decides which. The portal's assignment view names a place in its own words, so this resolves the
 * word against the records the feed placed and then checks the result against the role: a claim naming another
 * kind of place is reported rather than moved to a neighbour, because the pass would be choosing the breadth of
 * an authority the desk would refuse to grant in that shape anyway.
 *
 * Each half fails on its own, and each says which: a word with no place at all, a faculty or department claim
 * that names no record, a place named without a code, an institution-wide grant carrying a code it does not need.
 */
final class PortalGrantScope
{
    /**
     * The canonical scope key a grant for this role would carry, or null when the claim cannot be placed.
     */
    public function key(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row, RoleCode $role): ?string
    {
        $kind = strtolower($row->required('scope_kind'));
        $code = $row->optional('scope_code');
        $type = ScopeType::tryFrom($kind);

        if ($type === null) {
            return $this->unscoped($run, $row, $kind, $code);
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
