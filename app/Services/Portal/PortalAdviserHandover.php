<?php

namespace App\Services\Portal;

use App\Enums\RoleCode;
use App\Enums\ScopeType;

/**
 * The advisorship an institutional roster scopes to a programme, handed over as the units that programme carries.
 *
 * `course_advisor` is not a role these registers hold: no authority is granted over a programme. What the portal
 * records is a member of staff answering for the units of a programme, which is the relation the delivery desk
 * keeps as the lecturer an offering is assigned to. So one roster row becomes one handover per unit, each naming
 * the offering it grants `lecturer` over, and the programme is only how the units are found.
 *
 * The units come from the published link rather than from these registers, because the record that ties an
 * offering to a plan is written by the equivalences pass ahead of this one and does not exist at all during a
 * preview: the portal says which requirement each offering answers, and its requirement key is the programme, the
 * level and the course. The same reading {@see PortalEquivalenceWriter} places, so the two passes cannot disagree
 * about which programme a unit belongs to. Each code then reaches the register through the run, which is what
 * lets a preview name the unit it would grant over.
 */
final class PortalAdviserHandover
{
    /** The portal's word for an adviser, which is a list of units here rather than a case in the role catalogue. */
    public const string WORD = 'course_advisor';

    /** The place the portal scopes an advisorship to, which is no place a grant these registers hold can name. */
    private const string PROGRAMME = 'programme';

    public function __construct(private readonly PortalReader $reader) {}

    /**
     * The units each programme carries, as the portal links them: its code against the offering codes that
     * answer one of its requirements. Sorted and deduplicated so an officer reads each unit once, in order.
     *
     * @return array<string, list<string>>
     */
    public function units(): array
    {
        $units = [];
        foreach ($this->reader->rows('offering_requirements') as $row) {
            $programme = $this->programme($row->required('requirement_key'));
            if ($programme !== null) {
                $units[$programme][] = $row->required('offering_code');
            }
        }

        foreach ($units as $programme => $codes) {
            $codes = array_values(array_unique($codes));
            sort($codes);
            $units[$programme] = $codes;
        }

        return $units;
    }

    /**
     * One handover per unit the programme carries, each with the command that places a lecturer grant over it.
     *
     * @param  list<string>  $units
     */
    public function hand(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row, string $account, array $units): void
    {
        $programme = $this->advised($run, $row);
        if ($programme === null) {
            return;
        }

        $carried = $units[$programme] ?? [];
        if ($carried === []) {
            $run->refuse($this->unfound($row, $account, $programme));

            return;
        }

        foreach ($carried as $code) {
            $this->unit($run, $feed, $row, $account, $code);
        }
    }

    /**
     * The programme an advisorship names, reported when the portal scoped it somewhere else or left it nameless.
     */
    private function advised(PortalHydrationRun $run, PortalRow $row): ?string
    {
        $kind = strtolower($row->required('scope_kind'));
        if ($kind !== self::PROGRAMME) {
            $run->refuse($row->label().': the portal scopes an advisorship over a '.$kind
                .', and these registers carry it over the units a programme requires.');

            return null;
        }

        $programme = $row->optional('scope_code');
        if ($programme === null) {
            $run->refuse($row->label().': the portal scopes an advisorship to a programme without naming one'
                .', which a grant over a record needs.');
        }

        return $programme;
    }

    private function unit(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row, string $account, string $code): void
    {
        $offering = $feed->refer($run, $row, 'offerings', ['external_offering_id' => $code]);
        if ($offering === null) {
            return;
        }

        $run->refuse($row->label().' ('.$code.'): the portal gives '.$this->stated($row).' to the account '
            .$account.' holding '.$row->required('staff_code').'. These registers carry that as the lecturer the'
            .' unit is assigned to: authority:grant '.$account.' '.RoleCode::Lecturer->value.' '
            .ScopeType::Offering->key($offering).'.');
    }

    private function unfound(PortalRow $row, string $account, string $programme): string
    {
        return $row->label().': the portal gives '.$this->stated($row).' to the account '.$account.' holding '
            .$row->required('staff_code').', and no offering here answers a requirement of programme '
            .$programme.', so the advisorship has no unit to hand a lecturer grant over.';
    }

    /** The assignment in the portal's own words, which for an advisorship is the role and the programme it names. */
    private function stated(PortalRow $row): string
    {
        return strtolower($row->required('role_code')).' over '.$row->required('scope_kind').' '.$row->required('scope_code');
    }

    /**
     * The programme half of a requirement key, which is the portal's own reference rather than a column these
     * registers join on. A key that is not programme, level and course is left to the pass that reports it.
     */
    private function programme(string $key): ?string
    {
        $parts = explode('-', $key);

        return count($parts) === 3 && $parts[0] !== '' ? $parts[0] : null;
    }
}
