<?php

namespace App\Services\Portal;

use App\Enums\CurriculumStatus;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The plan a programme follows: one curriculum per pathway and every course it requires.
 *
 * The requirement view is a curriculum read one row per required course, so the plan itself is built from the
 * rows that name it. It is keyed on the legacy programme the roster importer resolves a department through, and
 * it carries the academic programme and pathway beside that key because the constraints between the two shapes
 * refuse a half-filled tuple. The portal publishes a single plan per programme with no version numbering of its
 * own, so the imported plan is number one and an officer's later revision stays a neighbour of it.
 *
 * What one row says once a plan has accepted it is {@see PortalCurriculumPlacement}'s to decide. This class holds
 * the authority around it: an approval is a named officer's act, so a plan the feed creates arrives as a draft, a
 * plan it finds already there keeps the status it was given, and a plan an officer has reviewed or approved keeps
 * the courses that plan was decided on. The academic tuple is filled only where a plan is still waiting for one: a
 * plan held under another academic programme carries no placements, because a course checked against it reads a
 * tuple that record does not have.
 */
final class PortalCurriculumWriter
{
    /** The plan the import writes, the portal publishing no version numbering of its own. */
    public const int PLAN_VERSION = 1;

    public function __construct(private readonly PortalCurriculumPlacement $placement) {}

    /**
     * @param  array<string, string>  $pathways  the portal's pathway codes mapped to the records placed for them
     */
    public function write(PortalHydrationRun $run, PortalViewFeed $feed, array $pathways): void
    {
        $walk = function (PortalHydrationRun $run, PortalRow $row) use ($feed, $pathways): void {
            $code = $row->required('programme_code');
            $legacy = $feed->refer($run, $row, 'programmes', ['code' => $code]);
            $core = $feed->refer($run, $row, 'academic_programmes', ['code' => $code]);
            $pathway = $this->pathway($run, $row, $pathways);
            if ($legacy === null || $core === null || $pathway === null) {
                return;
            }

            $plan = $this->plan($run, $row, $legacy, $core, $pathway);
            if ($plan === null) {
                $run->refuse($row->label().': the plan it belongs to is not one this feed writes, so the requirement is left alone.');

                return;
            }

            $this->assign($run, $feed, $row, $plan, $core);
        };

        $feed->walk($run, 'programme_requirements', $walk);
        foreach (['curricula', 'curriculum_courses'] as $table) {
            $run->record($table);
        }
    }

    /**
     * @param  array<string, string>  $pathways
     */
    private function pathway(PortalHydrationRun $run, PortalRow $row, array $pathways): ?string
    {
        $code = $row->required('pathway_code');
        $id = $pathways[$code] ?? null;
        if ($id === null) {
            $run->refuse($row->label().': the plan belongs to pathway '.$code.', which the published pathways do not carry.');
        }

        return $id;
    }

    private function plan(PortalHydrationRun $run, PortalRow $row, string $legacy, string $core, string $pathway): ?array
    {
        $key = ['programme_id' => $legacy, 'version' => self::PLAN_VERSION];
        $held = $this->held($run, $key);
        $attributes = ['academic_programme_id' => $core, 'academic_pathway_id' => $pathway];

        // A plan whose academic tuple is still empty is a gap this feed was asked to fill; one that already names a
        // programme belongs to the officer who set it, so those columns are guarded as parents and stay as they are.
        $parents = $held?->academic_programme_id === null ? [] : array_keys($attributes);
        if ($held === null) {
            $attributes['status'] = CurriculumStatus::Draft->value;
            $parents[] = 'status';
        }

        $id = $run->place($row->view, 'curricula', $key, $attributes, $parents);
        if ($id === null || $run->disputed('curricula', $key, 'academic_programme_id')) {
            return null;
        }

        return ['id' => $id, 'status' => $held?->status ?? CurriculumStatus::Draft->value];
    }

    /**
     * The plan these registers already hold for this programme, read once so the placement is decided on the state
     * this same reading held it under. A run that writes takes the lock; a preview reads it unlocked, since a
     * report-only load that held the plan would stand between an officer and the desk while promising nothing. A
     * preview placeholder answers as nothing: no register holds a plan beneath an id the run never wrote, and a
     * uuid column rejects the parameter rather than returning no row.
     *
     * @param  array<string, mixed>  $key
     */
    private function held(PortalHydrationRun $run, array $key): ?stdClass
    {
        if (PortalHydrationValues::provisional($key)) {
            return null;
        }

        $stored = DB::table('curricula')->where($key)
            ->when($run->ledger()->writing(), fn ($query) => $query->lockForUpdate())
            ->first(['academic_programme_id', 'status']);

        return $stored === null ? null : (object) $stored;
    }

    /**
     * Hand the row to the placement, stopping where the plan was decided on the courses it already holds.
     *
     * @param  array{id: string, status: string}  $plan
     */
    private function assign(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row, array $plan, string $core): void
    {
        if ($plan['status'] !== CurriculumStatus::Draft->value) {
            $run->refuse($row->label().': the reviewed or approved plan keeps its assigned courses unchanged.');

            return;
        }

        $this->placement->place($run, $feed, $row, $plan, $core);
    }
}
